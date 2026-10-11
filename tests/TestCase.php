<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //

    /** A user who passes every permission check (the super_admin role). */
    protected function superAdmin(): \App\Models\User
    {
        $u = \App\Models\User::factory()->create();
        $u->roles()->attach(\App\Models\Role::where('name', 'super_admin')->firstOrFail());

        return $u;
    }
}
