<?php

namespace Tests\Feature\Inbox;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MetaSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'page_access_token' => 'TOKEN-abcd1234', 'page_id' => '333', 'instagram_account_id' => '444',
        'app_secret' => 'SECRET-wxyz9876', 'verify_token' => 'VERIFY-pqrs5555', 'is_enabled' => true,
    ];

    private function save(array $data = self::FIELDS): void
    {
        $this->actingAs($this->superAdmin())->put('/business-settings/integrations/meta', $data)->assertSessionHasNoErrors();
    }

    public function test_secrets_are_stored_masked_and_kept_when_untouched(): void
    {
        $this->save();
        $this->assertSame('TOKEN-abcd1234', Integration::credentials('meta_pages')['page_access_token']);
        $this->assertTrue(Integration::isEnabled('meta_pages'));

        $this->get('/business-settings/integrations')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('metaPages.page_access_token', '••••1234')
            ->where('metaPages.app_secret', '••••9876')
            ->where('metaPages.verify_token', '••••5555')
            ->where('metaPages.page_id', '333')
            ->where('metaPages.instagram_account_id', '444')
            ->where('metaWebhookUrl', url('/api/webhooks/meta')));

        $this->save(['page_access_token' => '••••1234'] + self::FIELDS);
        $this->assertSame('TOKEN-abcd1234', Integration::credentials('meta_pages')['page_access_token']);
    }

    public function test_settings_need_settings_manage(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/business-settings/integrations/meta', self::FIELDS)->assertForbidden();
        $this->post('/business-settings/integrations/meta/test')->assertForbidden();
    }

    public function test_connection_test_subscribes_and_shows_page_name(): void
    {
        $this->save();
        Http::fake(['*subscribed_apps' => Http::response(['success' => true]), '*' => Http::response(['id' => '333', 'name' => 'Kawaii Cart'])]);

        $this->post('/business-settings/integrations/meta/test')->assertSessionHas('success', 'Connected to Kawaii Cart.');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/333/subscribed_apps'));
    }

    public function test_connection_test_shows_metas_error(): void
    {
        $this->save();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401)]);

        $this->post('/business-settings/integrations/meta/test')->assertSessionHas('error', 'Invalid OAuth access token.');
    }

    public function test_inbox_page_shows_when_only_meta_is_connected(): void
    {
        $this->save();

        $this->get('/inbox')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('inbox/Index')->where('inbox', true));
    }

    public function test_inbox_hidden_when_nothing_connected(): void
    {
        $this->save(['is_enabled' => false] + self::FIELDS);

        $this->get('/inbox')->assertNotFound();
    }
}
