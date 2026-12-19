<?php

namespace Tests\Feature\Inbox;

use App\Models\InboxConversation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_reply_window_is_24_hours_from_last_inbound(): void
    {
        $c = new InboxConversation(['last_inbound_at' => now()->subHours(23)]);
        $this->assertTrue($c->windowOpen());
        $c->last_inbound_at = now()->subHours(25);
        $this->assertFalse($c->windowOpen());
        $c->last_inbound_at = null;
        $this->assertFalse($c->windowOpen());
    }

    public function test_inbox_permission_is_in_the_catalogue(): void
    {
        $this->assertContains('inbox.use', Permissions::names());
        $this->assertTrue($this->superAdmin()->can('inbox.use'));
        $this->assertFalse(User::factory()->create()->can('inbox.use'));
        $this->assertDatabaseHas('permissions', ['name' => 'inbox.use']);
    }
}
