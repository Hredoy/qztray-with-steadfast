<?php

namespace App\Services\Access;

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 81: the only place users get roles and roles get permissions. Its job is to keep the shop from locking itself out
 * or escalating by accident: there is always at least one super admin, only a super admin can hand out or take away that
 * role, and the super_admin role itself is fixed.
 */
class AccessManager
{
    public const SUPER = 'super_admin';

    public function superAdminRole(): Role
    {
        return Role::where('name', self::SUPER)->firstOrFail();
    }

    public function superAdminCount(): int
    {
        return DB::table('role_user')->where('role_id', $this->superAdminRole()->id)->count();
    }

    /** @param  int[]  $roleIds */
    public function assignUser(User $actor, User $target, array $roleIds, ?int $departmentId, ?int $designationId): User
    {
        return DB::transaction(function () use ($actor, $target, $roleIds, $departmentId, $designationId) {
            $super = $this->superAdminRole();
            $had = $target->roles()->where('roles.id', $super->id)->exists();
            $will = in_array($super->id, array_map('intval', $roleIds), true);

            if ($had !== $will) {
                $actor->isSuperAdmin() || throw ValidationException::withMessages(['roles' => 'Only a super admin can grant or remove the super admin role.']);
                if ($had && ! $will && $this->superAdminCount() <= 1) {
                    throw ValidationException::withMessages(['roles' => 'There must always be at least one super admin.']);
                }
            }
            $target->roles()->sync($roleIds);
            $target->forceFill(['department_id' => $departmentId, 'designation_id' => $designationId])->save();

            return $target->fresh();
        });
    }

    /** @param  list<string>  $permissions names from the catalogue */
    public function saveRole(?Role $role, string $name, ?string $label, array $permissions): Role
    {
        if ($role?->name === self::SUPER) {
            throw ValidationException::withMessages(['role' => 'The super admin role cannot be changed.']);
        }
        $name = strtolower(trim($name));
        if (! preg_match('/^[a-z][a-z0-9_]{1,39}$/', $name) || $name === self::SUPER) {
            throw ValidationException::withMessages(['name' => 'Use 2-40 lowercase letters, numbers or underscores, starting with a letter.']);
        }
        if (Role::where('name', $name)->when($role, fn ($q) => $q->where('id', '!=', $role->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'A role with this name already exists.']);
        }
        $unknown = array_diff($permissions, Permissions::names());
        if ($unknown) {
            throw ValidationException::withMessages(['permissions' => 'Unknown permission: '.implode(', ', $unknown)]);
        }

        return DB::transaction(function () use ($role, $name, $label, $permissions) {
            Permissions::sync();
            $role = $role ? tap($role)->update(['name' => $name, 'label' => $label]) : Role::create(['name' => $name, 'label' => $label]);
            $role->permissions()->sync(\App\Models\Permission::whereIn('name', $permissions)->pluck('id')->all());

            return $role->fresh('permissions');
        });
    }

    /** Removes a role; people who held it simply lose what it granted. */
    public function deleteRole(Role $role): void
    {
        if ($role->name === self::SUPER) {
            throw ValidationException::withMessages(['role' => 'The super admin role cannot be deleted.']);
        }
        $role->delete(); // pivot rows cascade
    }
}
