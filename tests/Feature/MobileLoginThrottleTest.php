<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileLoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_guessing_from_the_app_login_is_slowed_down(): void
    {
        $try = fn () => $this->postJson('/api/mobile/auth/login', ['email' => 'a@b.test', 'password' => 'wrong']);
        foreach (range(1, 5) as $i) {
            $this->assertNotSame(429, $try()->status());
        }
        $try()->assertStatus(429);
    }
}
