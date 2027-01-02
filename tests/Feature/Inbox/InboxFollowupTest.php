<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Notifications\FakesFirebase;
use Tests\TestCase;

class InboxFollowupTest extends TestCase
{
    use FakesFirebase, RefreshDatabase;

    private function url(string $path): string
    {
        return "/inbox/data/$path";
    }

    private function chat(string $id, ?string $followup, string $name = 'Rahim'): InboxConversation
    {
        return InboxConversation::create(['channel' => 'whatsapp', 'external_id' => $id, 'phone' => $id, 'name' => $name, 'followup_at' => $followup, 'last_message_at' => now()]);
    }

    private function device(User $user, string $token): void
    {
        $user->apiTokens()->firstOrCreate(['token_hash' => hash('sha256', $token)], ['name' => 't']);
        app('auth')->forgetGuards();
        $this->postJson('/api/mobile/push-token', ['token' => $this->fcmToken($token)], ['Authorization' => "Bearer $token"])->assertOk();
    }

    public function test_followup_date_is_saved_and_cleared(): void
    {
        $chat = $this->chat('1', null);
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url("conversations/{$chat->id}/lead"), ['lead_status' => 'interested', 'followup_at' => '2026-12-25'])
            ->assertOk()->assertJsonPath('conversation.followup_at', '2026-12-25');
        $this->assertSame('2026-12-25', $chat->fresh()->followup_at->toDateString());

        $this->putJson($this->url("conversations/{$chat->id}/lead"), ['lead_status' => 'interested', 'followup_at' => null])
            ->assertOk()->assertJsonPath('conversation.followup_at', null);
        $this->assertNull($chat->fresh()->followup_at);
    }

    public function test_lead_without_followup_field_leaves_the_date_untouched(): void
    {
        $chat = $this->chat('1', '2026-12-25');
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url("conversations/{$chat->id}/lead"), ['lead_status' => 'won', 'lead_note' => 'x'])->assertOk();

        $this->assertSame('2026-12-25', $chat->fresh()->followup_at->toDateString());
    }

    public function test_invalid_followup_date_is_rejected(): void
    {
        $chat = $this->chat('1', null);
        $this->actingAs($this->superAdmin());

        $this->putJson($this->url("conversations/{$chat->id}/lead"), ['lead_status' => null, 'followup_at' => 'tomorrow'])->assertStatus(422);
        $this->putJson($this->url("conversations/{$chat->id}/lead"), ['lead_status' => null, 'followup_at' => '25/12/2026'])->assertStatus(422);
    }

    public function test_due_filter_returns_today_and_overdue_only(): void
    {
        $this->chat('1', today(InboxConversation::FOLLOWUP_TIMEZONE)->subDay()->toDateString(), 'Overdue');
        $this->chat('2', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString(), 'Today');
        $this->chat('3', today(InboxConversation::FOLLOWUP_TIMEZONE)->addDay()->toDateString(), 'Later');
        $this->chat('4', null, 'None');
        $this->actingAs($this->superAdmin());

        $names = collect($this->getJson($this->url('conversations?followup=due'))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Overdue', 'Today'], $names);
    }

    public function test_unknown_followup_value_is_ignored(): void
    {
        $this->chat('1', today(InboxConversation::FOLLOWUP_TIMEZONE)->addDay()->toDateString());
        $this->chat('2', null);
        $this->actingAs($this->superAdmin());

        $this->getJson($this->url('conversations?followup=garbage'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_reminder_command_pushes_staff_and_never_calls_a_channel(): void
    {
        $this->firebase();
        $this->device($this->superAdmin(), 'boss');
        $this->device(User::factory()->create(), 'other');
        $this->chat('1', today(InboxConversation::FOLLOWUP_TIMEZONE)->subDay()->toDateString(), 'Overdue');
        $this->chat('2', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString(), 'Today');
        $this->chat('3', today(InboxConversation::FOLLOWUP_TIMEZONE)->addDay()->toDateString(), 'Later');

        $this->artisan('inbox:followup-reminders')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(['Inbox follow-ups'], $this->told('boss'));
        $this->assertSame('Follow-ups due today: 2', $this->pushes()[0]['message']);
    }

    public function test_reminder_text_carries_no_customer_name_or_phone(): void
    {
        $this->firebase();
        $this->device($this->superAdmin(), 'boss');
        $this->chat('8801712345678', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString(), 'Secret Customer');

        $this->artisan('inbox:followup-reminders')->assertSuccessful();

        $text = json_encode($this->pushes());
        $this->assertSame('Follow-ups due today: 1', $this->pushes()[0]['message']);
        $this->assertStringNotContainsString('Secret', $text);
        $this->assertStringNotContainsString('8801712345678', $text);
    }

    public function test_due_boundary_follows_the_dhaka_day_not_utc(): void
    {
        $this->chat('1', '2026-12-20', 'Tomorrow');
        $this->chat('2', '2026-12-21', 'DayAfter');
        $this->actingAs($this->superAdmin());

        // 02:30 on 20 Dec in Dhaka, still 19 Dec in UTC.
        $this->travelTo(Carbon::parse('2026-12-19 20:30', 'UTC'));
        $names = collect($this->getJson($this->url('conversations?followup=due'))->json('data'))->pluck('name')->all();
        $this->assertSame(['Tomorrow'], $names);

        // 16:00 on 19 Dec in Dhaka.
        $this->travelTo(Carbon::parse('2026-12-19 10:00', 'UTC'));
        $this->getJson($this->url('conversations?followup=due'))->assertJsonCount(0, 'data');
    }

    public function test_reminder_count_follows_the_dhaka_day(): void
    {
        $this->firebase();
        $this->device($this->superAdmin(), 'boss');
        $this->chat('1', '2026-12-20');
        $this->chat('2', '2026-12-21');

        $this->travelTo(Carbon::parse('2026-12-19 10:00', 'UTC'));
        $this->artisan('inbox:followup-reminders')->assertSuccessful();
        Http::assertNothingSent();

        $this->travelTo(Carbon::parse('2026-12-19 20:30', 'UTC'));
        $this->artisan('inbox:followup-reminders')->assertSuccessful();
        $this->assertSame('Follow-ups due today: 1', $this->pushes()[0]['message']);
    }

    public function test_reminder_is_scheduled_once_at_nine_dhaka(): void
    {
        $this->artisan('list'); // boots the console kernel, which registers the schedule
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command, 'inbox:followup-reminders'));

        $this->assertCount(1, $events);
        $this->assertSame('0 9 * * *', $events->first()->expression);
        $this->assertSame('Asia/Dhaka', (string) $events->first()->timezone);
    }

    public function test_no_due_followups_sends_nothing(): void
    {
        Http::fake();
        $this->device($this->superAdmin(), 'boss');
        $this->chat('1', today(InboxConversation::FOLLOWUP_TIMEZONE)->addDay()->toDateString());
        $this->chat('2', null);

        $this->artisan('inbox:followup-reminders')->assertSuccessful();

        Http::assertNothingSent();
    }
}
