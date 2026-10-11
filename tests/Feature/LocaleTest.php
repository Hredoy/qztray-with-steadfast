<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_switch_locale_and_it_persists(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => 'bn'])->assertRedirect();
        $this->assertSame('bn', $user->fresh()->locale);

        $this->actingAs($user->fresh())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'bn')
                ->where('availableLocales', ['en' => 'English', 'bn' => 'বাংলা']));
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertNull($user->fresh()->locale);
    }

    public function test_default_locale_is_english(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_guest_locale_comes_from_session(): void
    {
        $this->withSession(['locale' => 'bn'])->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
    }
}
