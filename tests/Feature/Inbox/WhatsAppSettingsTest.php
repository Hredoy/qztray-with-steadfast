<?php

namespace Tests\Feature\Inbox;

use App\Models\Integration;
use App\Models\User;
use App\Services\Inbox\WhatsAppCloud;
use App\Services\Inbox\WhatsAppException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class WhatsAppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'access_token' => 'TOKEN-abcd1234', 'phone_number_id' => '111', 'business_account_id' => '222',
        'app_secret' => 'SECRET-wxyz9876', 'verify_token' => 'VERIFY-pqrs5555', 'is_enabled' => true,
    ];

    private function save(array $data = self::FIELDS): void
    {
        $this->actingAs($this->superAdmin())->put('/business-settings/integrations/whatsapp', $data)->assertSessionHasNoErrors();
    }

    public function test_secrets_are_stored_and_masked_and_kept_when_untouched(): void
    {
        $this->save();
        $this->assertSame('TOKEN-abcd1234', Integration::credentials('whatsapp_cloud')['access_token']);
        $this->assertTrue(Integration::isEnabled('whatsapp_cloud'));

        $this->get('/business-settings/integrations')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('whatsappCloud.access_token', '••••1234')
            ->where('whatsappCloud.app_secret', '••••9876')
            ->where('whatsappCloud.verify_token', '••••5555')
            ->where('whatsappCloud.phone_number_id', '111'));

        $this->save(['access_token' => '••••1234'] + self::FIELDS);
        $this->assertSame('TOKEN-abcd1234', Integration::credentials('whatsapp_cloud')['access_token']);
    }

    public function test_settings_need_settings_manage(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/business-settings/integrations/whatsapp', self::FIELDS)->assertForbidden();
        $this->post('/business-settings/integrations/whatsapp/test')->assertForbidden();
    }

    public function test_connection_test_subscribes_the_app_and_shows_the_number(): void
    {
        $this->save();
        Http::fake(['*subscribed_apps' => Http::response(['success' => true]), '*' => Http::response(['display_phone_number' => '+880 1700-000000'])]);

        $this->post('/business-settings/integrations/whatsapp/test')->assertSessionHas('success', fn ($m) => str_contains($m, '+880 1700-000000'));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/222/subscribed_apps') && $r->hasHeader('Authorization', 'Bearer TOKEN-abcd1234'));
    }

    public function test_connection_test_shows_metas_error(): void
    {
        $this->save();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401)]);

        $this->post('/business-settings/integrations/whatsapp/test')->assertSessionHas('error', 'Invalid OAuth access token.');
    }

    public function test_only_templates_without_variables_are_offered(): void
    {
        $this->save();
        Http::fake(['*message_templates*' => Http::response(['data' => [
            ['name' => 'hello', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Hello!']]],
            ['name' => 'named', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Hi {{1}}']]],
            ['name' => 'draft', 'language' => 'en', 'status' => 'PENDING', 'components' => [['type' => 'BODY', 'text' => 'x']]],
        ]])]);

        $this->assertSame([['name' => 'hello', 'language' => 'en', 'body' => 'Hello!']], app(WhatsAppCloud::class)->templates());
    }

    public function test_unreachable_meta_is_a_whatsapp_exception(): void
    {
        $this->save();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));

        $this->expectException(WhatsAppException::class);
        app(WhatsAppCloud::class)->sendText('8801700000000', 'hi');
    }
}
