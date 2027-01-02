<?php

namespace Tests\Feature\Access;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessManager;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::firstOrCreate(['name' => 'access_manager'], ['label' => 'Access manager']));
        $role = Role::where('name', 'access_manager')->first();
        $role->permissions()->sync(\App\Models\Permission::whereIn('name', ['roles.manage'])->pluck('id'));

        return $u;
    }

    public function test_the_page_needs_roles_manage_and_lists_everything(): void
    {
        $this->actingAs(User::factory()->create())->get(route('settings.access.index'))->assertForbidden();

        $admin = $this->superAdmin();
        Department::create(['name' => 'Sales']);
        $this->actingAs($admin)->get(route('settings.access.index'))->assertInertia(fn (Assert $p) => $p->component('settings/Access')
            ->has('users', 2)->has('roles')->has('departments', 1)->has('catalogue.reports', 2)->where('canGrantSuper', true)
            ->where('roles', fn ($roles) => collect($roles)->firstWhere('name', 'super_admin')['locked'] === true));
        $this->actingAs($this->manager())->get(route('settings.access.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('canGrantSuper', false));
    }

    public function test_adding_a_user_needs_roles_manage_and_cannot_hand_out_super_admin(): void
    {
        $cashier = Role::firstOrCreate(['name' => 'cashier']);
        $form = ['name' => 'Tisha', 'email' => 'new@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123', 'role_ids' => [$cashier->id]];

        $this->actingAs(User::factory()->create())->post(route('settings.access.users.store'), $form)->assertForbidden();

        $super = app(AccessManager::class)->superAdminRole();
        $this->actingAs($this->manager())->post(route('settings.access.users.store'), ['role_ids' => [$super->id]] + $form)->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);

        $this->post(route('settings.access.users.store'), $form)->assertSessionHasNoErrors();
        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame(['cashier'], $user->roles()->pluck('name')->all());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret-pass-123', $user->password));

        $this->post(route('settings.access.users.store'), $form)->assertSessionHasErrors('email');
    }

    public function test_the_catalogue_is_synced_into_permission_rows(): void
    {
        Permissions::sync();
        foreach (Permissions::names() as $n) {
            $this->assertDatabaseHas('permissions', ['name' => $n]);
        }
        $this->assertSame('Use the point of sale and open / close a register', Permissions::label('pos.use'));
        $this->assertSame('unknown.thing', Permissions::label('unknown.thing'));
    }

    public function test_create_edit_and_delete_a_role_with_permissions(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('settings.access.roles.store'), ['name' => 'Stock_Clerk', 'label' => 'Stock clerk', 'permissions' => ['reports.view', 'prices.view']])->assertSessionHasNoErrors();
        $role = Role::where('name', 'stock_clerk')->firstOrFail();
        $this->assertEqualsCanonicalizing(['reports.view', 'prices.view'], $role->permissions()->pluck('name')->all());

        $this->put(route('settings.access.roles.update', $role), ['name' => 'stock_clerk', 'label' => 'Clerk', 'permissions' => ['pos.use']])->assertSessionHasNoErrors();
        $this->assertSame(['pos.use'], $role->fresh()->permissions()->pluck('name')->all());
        $this->assertSame('Clerk', $role->fresh()->label);

        $u = User::factory()->create();
        $u->roles()->attach($role);
        $this->assertTrue($u->hasPermission('pos.use'));
        $this->delete(route('settings.access.roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertNull(Role::find($role->id));
        $this->assertSame(0, $u->roles()->count());
    }

    public function test_role_validation(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('settings.access.roles.store'), ['name' => 'Bad Name!', 'permissions' => []])->assertSessionHasErrors('name');
        $this->post(route('settings.access.roles.store'), ['name' => 'super_admin', 'permissions' => []])->assertSessionHasErrors('name');
        $this->post(route('settings.access.roles.store'), ['name' => 'cashier', 'permissions' => []])->assertSessionHasErrors('name');    // exists already
        $this->post(route('settings.access.roles.store'), ['name' => 'viewer2', 'permissions' => ['made.up']])->assertSessionHasErrors('permissions');
        $this->post(route('settings.access.roles.store'), ['name' => 'viewer2', 'permissions' => ['*']])->assertSessionHasErrors('permissions');   // the wildcard is never assignable
    }

    public function test_the_super_admin_role_is_fixed(): void
    {
        $this->actingAs($this->superAdmin());
        $super = Role::where('name', 'super_admin')->firstOrFail();

        $this->put(route('settings.access.roles.update', $super), ['name' => 'boss', 'permissions' => []])->assertSessionHasErrors('role');
        $this->delete(route('settings.access.roles.destroy', $super))->assertSessionHasErrors('role');
        $this->assertSame('super_admin', $super->fresh()->name);
        $this->assertTrue($super->permissions()->where('name', '*')->exists());
    }

    public function test_assigning_roles_department_and_designation(): void
    {
        $this->actingAs($this->manager());
        $u = User::factory()->create();
        $cashier = Role::where('name', 'cashier')->firstOrFail();
        $dept = Department::create(['name' => 'Retail']);
        $desig = Designation::create(['name' => 'Shift lead']);

        $this->post(route('settings.access.users.update', $u), ['role_ids' => [$cashier->id], 'department_id' => $dept->id, 'designation_id' => $desig->id])->assertSessionHasNoErrors();

        $u->refresh();
        $this->assertSame([$cashier->id], $u->roles()->pluck('roles.id')->all());
        $this->assertSame([$dept->id, $desig->id], [$u->department_id, $u->designation_id]);
        $this->assertTrue($u->hasPermission('pos.use'));
        $this->post(route('settings.access.users.update', $u), ['role_ids' => [], 'department_id' => null, 'designation_id' => null])->assertSessionHasNoErrors();
        $this->assertSame(0, $u->roles()->count());
        $this->post(route('settings.access.users.update', $u), ['role_ids' => [999]])->assertSessionHasErrors('role_ids.0');
    }

    public function test_only_a_super_admin_can_grant_or_remove_super_admin(): void
    {
        $super = Role::where('name', 'super_admin')->firstOrFail();
        $boss = $this->superAdmin();
        $target = User::factory()->create();

        $this->actingAs($this->manager())->post(route('settings.access.users.update', $target), ['role_ids' => [$super->id]])->assertSessionHasErrors('roles');
        $this->assertFalse($target->isSuperAdmin());

        $this->actingAs($boss)->post(route('settings.access.users.update', $target), ['role_ids' => [$super->id]])->assertSessionHasNoErrors();
        $this->assertTrue($target->fresh()->isSuperAdmin());
        $this->actingAs($this->manager())->post(route('settings.access.users.update', $target), ['role_ids' => []])->assertSessionHasErrors('roles');   // cannot take it away either
        $this->assertTrue($target->fresh()->isSuperAdmin());
    }

    public function test_the_last_super_admin_cannot_be_demoted(): void
    {
        $only = $this->superAdmin();
        $this->actingAs($only);
        $this->assertSame(1, app(AccessManager::class)->superAdminCount());

        $this->post(route('settings.access.users.update', $only), ['role_ids' => []])->assertSessionHasErrors('roles');
        $this->assertTrue($only->fresh()->isSuperAdmin());

        $second = $this->superAdmin();
        $this->post(route('settings.access.users.update', $second), ['role_ids' => []])->assertSessionHasNoErrors();   // two admins: one may step down
        $this->assertSame(1, app(AccessManager::class)->superAdminCount());
    }

    public function test_departments_and_designations_crud(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('settings.access.lookups.store', 'departments'), ['name' => 'Warehouse'])->assertSessionHasNoErrors();
        $this->post(route('settings.access.lookups.store', 'departments'), ['name' => 'Warehouse'])->assertSessionHasErrors('name');
        $d = Department::firstOrFail();
        $this->put(route('settings.access.lookups.update', ['departments', $d->id]), ['name' => 'Stores'])->assertSessionHasNoErrors();
        $this->assertSame('Stores', $d->fresh()->name);

        $u = User::factory()->create(['department_id' => $d->id]);
        $this->delete(route('settings.access.lookups.destroy', ['departments', $d->id]))->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->department_id);                      // the person keeps working

        $seeded = Designation::count(); // HR seeds the default designations
        $this->post(route('settings.access.lookups.store', 'designations'), ['name' => 'Shift lead'])->assertSessionHasNoErrors();
        $this->assertSame($seeded + 1, Designation::count());
        $this->post('/settings/access/nonsense', ['name' => 'x'])->assertNotFound();
    }

    public function test_business_settings_need_settings_manage(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/settings/tax', '/settings/preorder', '/settings/loyalty', '/settings/discount-limits', '/business-settings/whatsapp', '/business-settings/integrations'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put('/settings/tax', ['rate' => 5, 'inclusive' => false])->assertForbidden();

        $u = User::factory()->create();
        $role = Role::create(['name' => 'settings_only', 'label' => 'Settings']);
        $role->permissions()->sync(\App\Models\Permission::where('name', 'settings.manage')->pluck('id'));
        $u->roles()->attach($role);
        $this->actingAs($u)->get('/settings/tax')->assertOk();
        $this->get('/settings/access')->assertForbidden();   // settings.manage does not open access management
    }

    public function test_audit_command_flags_unguarded_sensitive_routes_and_passes_guarded_ones(): void
    {
        $this->artisan('erp:audit-gates')->assertExitCode(0);
        $out = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringNotContainsString('/settings/access', $out);          // guarded by can:roles.manage
        $this->assertStringNotContainsString('/pos/checkout', $out);             // Gate::authorize inside the controller
        $this->assertStringNotContainsString('/reports/{key}', $out);            // @gate per-report
        $this->artisan('erp:audit-gates', ['--all' => true])->expectsOutputToContain('roles.manage')->expectsOutputToContain('pos.use')->assertExitCode(0);
    }
}
