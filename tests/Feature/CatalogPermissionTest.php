<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_catalogue_needs_the_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/categories')->assertOk();
        foreach (['/categories', '/brands', '/units', '/taxes'] as $url) {
            $this->post($url, ['name' => 'X'])->assertForbidden();
        }

        $this->actingAs($this->superAdmin())->post('/categories', ['name' => 'X'])->assertSessionHasNoErrors();
    }
}
