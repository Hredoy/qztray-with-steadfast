<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InboxPageTest extends TestCase
{
    use RefreshDatabase;

    private function connect(): void
    {
        Integration::upsertCredentials('whatsapp_cloud', 'W', ['phone_number_id' => '111'], true);
    }

    public function test_page_shows_when_connected(): void
    {
        $this->connect();
        InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '1', 'unread_count' => 3]);

        $this->actingAs($this->superAdmin())->get('/inbox')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('inbox/Index')
            ->where('inbox', true)
            ->where('inboxUnread', 1));
    }

    public function test_hidden_when_not_connected(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/inbox')->assertNotFound();
        $this->get('/business-settings/integrations')->assertInertia(fn (AssertableInertia $p) => $p->where('inbox', false));
    }

    public function test_hidden_without_permission(): void
    {
        $this->connect();
        $this->actingAs(User::factory()->create());
        $this->get('/inbox')->assertForbidden();
        $this->get('/settings/profile')->assertInertia(fn (AssertableInertia $p) => $p->where('inbox', false)->where('inboxUnread', 0));
    }

    public function test_menu_flag_is_on_when_only_meta_is_connected(): void
    {
        Integration::upsertCredentials('meta_pages', 'M', ['page_id' => '333'], true);

        $this->actingAs($this->superAdmin())->get('/business-settings/integrations')->assertInertia(fn (AssertableInertia $p) => $p->where('inbox', true));
    }
}
