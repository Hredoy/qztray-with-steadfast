<?php

namespace Tests\Feature\Roles;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperAdminGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_role_is_seeded_with_wildcard(): void
    {
        $role = Role::where('name', 'super_admin')->firstOrFail();
        $this->assertSame(['*'], $role->permissions()->pluck('name')->all());
    }

    public function test_super_admin_passes_any_gate(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', 'super_admin')->first());

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue(Gate::forUser($user)->allows('anything.at.all'));
    }

    public function test_regular_user_is_not_super_admin_and_denied(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isSuperAdmin());
        $this->assertTrue(Gate::forUser($user)->denies('anything.at.all'));
    }

    public function test_user_has_department_and_designation_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['department_id', 'designation_id']));
        $this->assertTrue(Schema::hasTable('departments') && Schema::hasTable('designations'));
    }
}
