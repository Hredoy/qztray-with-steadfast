<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeatureFlagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_flags_default_to_false(): void
    {
        $flags = Feature::all();

        $this->assertNotEmpty($flags);
        $this->assertArrayHasKey('sales.quotations', $flags);
        $this->assertArrayHasKey('settings.roles', $flags);
        $this->assertSame([], array_filter($flags));
        $this->assertFalse(Feature::on('catalog'));
        $this->assertFalse(Feature::on('does.not.exist'));
    }

    public function test_group_key_or_non_boolean_is_not_on(): void
    {
        $this->assertFalse(Feature::on('sales'));
        $this->assertFalse(Feature::on('settings'));

        config(['features.catalog' => 'yes']);
        $this->assertFalse(Feature::on('catalog'));
    }

    public function test_config_override_turns_a_flag_on(): void
    {
        config(['features.sales.quotations' => true, 'features.catalog' => true]);

        $this->assertTrue(Feature::on('sales.quotations'));
        $this->assertTrue(Feature::on('catalog'));
        $this->assertFalse(Feature::on('sales.preorders'));
    }

    public function test_inertia_shares_flags_and_keeps_existing_props(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('flags', Feature::all())
                ->where('flags', fn ($flags) => $flags['catalog'] === false
                    && $flags['sales.quotations'] === false
                    && count(array_filter($flags->toArray())) === 0)
                ->where('locale', 'en')
                ->has('auth')
                ->has('flash'));
    }

    public function test_inertia_shares_overridden_flag(): void
    {
        config(['features.reports' => true]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('flags', fn ($flags) => $flags['reports'] === true
                    && $flags['catalog'] === false));
    }

    public function test_non_boolean_override_is_false_in_shared_flags(): void
    {
        config(['features.catalog' => 'yes', 'features.reports' => 1]);

        $this->assertFalse(Feature::all()['catalog']);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('flags.catalog', false)
                ->where('flags.reports', false));
    }
}
