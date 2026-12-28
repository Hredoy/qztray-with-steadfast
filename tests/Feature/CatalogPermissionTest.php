<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_role_holding_the_permission_can_write_and_others_cannot_attach_media(): void
    {
        $role = Role::create(['name' => 'stock']);
        $role->permissions()->attach(DB::table('permissions')->where('name', 'catalog.manage')->value('id'));
        $staff = User::factory()->create();
        $staff->roles()->attach($role);
        $this->actingAs($staff)->post('/brands', ['name' => 'Acme'])->assertRedirect();

        $this->actingAs(User::factory()->create())
            ->post('/products', ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
    }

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
