<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessManager;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Day 81: Settings > Team & Access. Guarded by the roles.manage permission in the route group. */
class AccessController extends Controller
{
    public function __construct(private AccessManager $access) {}

    public function index(Request $request)
    {
        Permissions::sync();
        $roles = Role::with('permissions:id,name')->withCount('users')->orderBy('name')->get();

        return Inertia::render('settings/Access', [
            'users' => User::with('roles:id,name,label')->orderBy('name')->get(['id', 'name', 'email', 'department_id', 'designation_id'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'department_id' => $u->department_id, 'designation_id' => $u->designation_id,
                    'role_ids' => $u->roles->pluck('id')->values(), 'is_super' => $u->roles->contains('name', AccessManager::SUPER)]),
            'roles' => $roles->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->name, 'label' => $r->label, 'users_count' => $r->users_count, 'locked' => $r->name === AccessManager::SUPER,
                'permissions' => $r->permissions->pluck('name')->reject(fn ($n) => $n === '*')->values()]),
            'departments' => Department::withCount('users')->orderBy('name')->get(['id', 'name']),
            'designations' => Designation::withCount('users')->orderBy('name')->get(['id', 'name']),
            'catalogue' => collect(Permissions::CATALOGUE)->map(fn ($perms) => collect($perms)->map(fn ($label, $name) => ['name' => $name, 'label' => $label])->values())->all(),
            'canGrantSuper' => $request->user()->isSuperAdmin(),
            'superRoleId' => $this->access->superAdminRole()->id,
        ]);
    }

    /** The only way to create an account now that public sign-up is closed. */
    public function storeUser(Request $request, CreateNewUser $create)
    {
        $d = $this->accessData($request);
        // One transaction: a refused role must not leave a half-made account behind.
        $user = DB::transaction(function () use ($request, $create, $d) {
            $user = $create->create($request->only('name', 'email', 'password', 'password_confirmation'));

            return $this->access->assignUser($request->user(), $user, $d['role_ids'], $d['department_id'] ?? null, $d['designation_id'] ?? null);
        });

        return back()->with('success', "{$user->name} added.");
    }

    public function updateUser(Request $request, User $user)
    {
        $d = $this->accessData($request);
        $this->access->assignUser($request->user(), $user, $d['role_ids'], $d['department_id'] ?? null, $d['designation_id'] ?? null);

        return back()->with('success', "Access updated for {$user->name}.");
    }

    public function storeRole(Request $request)
    {
        $d = $this->roleData($request);
        $this->access->saveRole(null, $d['name'], $d['label'] ?? null, $d['permissions'] ?? []);

        return back()->with('success', 'Role created.');
    }

    public function updateRole(Request $request, Role $role)
    {
        $d = $this->roleData($request);
        $this->access->saveRole($role, $d['name'], $d['label'] ?? null, $d['permissions'] ?? []);

        return back()->with('success', 'Role updated.');
    }

    public function destroyRole(Role $role)
    {
        $this->access->deleteRole($role);

        return back()->with('success', 'Role deleted.');
    }

    /** Departments and designations share one tiny CRUD. */
    public function storeLookup(Request $request, string $kind)
    {
        $model = $this->model($kind);
        $d = $request->validate(['name' => ['required', 'string', 'max:100', "unique:{$kind},name"]]);
        $model::create($d);

        return back();
    }

    public function updateLookup(Request $request, string $kind, int $id)
    {
        $row = $this->model($kind)::findOrFail($id);
        $d = $request->validate(['name' => ['required', 'string', 'max:100', "unique:{$kind},name,{$id}"]]);
        $row->update($d);

        return back();
    }

    public function destroyLookup(string $kind, int $id)
    {
        $this->model($kind)::findOrFail($id)->delete(); // users keep working: their link is nulled by the foreign key

        return back();
    }

    private function accessData(Request $request): array
    {
        return $request->validate([
            'role_ids' => ['present', 'array'], 'role_ids.*' => ['integer', 'exists:roles,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
        ]);
    }

    private function roleData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:40'], 'label' => ['nullable', 'string', 'max:80'], 'permissions' => ['nullable', 'array'], 'permissions.*' => ['string']]);
    }

    /** @return class-string<Department|Designation> */
    private function model(string $kind): string
    {
        return match ($kind) {
            'departments' => Department::class,
            'designations' => Designation::class,
            default => abort(404),
        };
    }
}
