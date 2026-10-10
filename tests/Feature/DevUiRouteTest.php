<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DevUiRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_ui_gallery_is_not_registered_outside_local(): void
    {
        $this->assertFalse(app()->environment('local'));
        $this->assertFalse(Route::has('dev.ui'));

        $this->actingAs(User::factory()->create())
            ->get('/dev/ui')
            ->assertNotFound();
    }
}
