<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\User;
use App\Support\Erp\TaxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogLookupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_units_are_seeded_and_products_have_lookup_columns(): void
    {
        $this->assertEqualsCanonicalizing(['pcs', 'box', 'set'], Unit::pluck('name')->all());
        foreach (['tax_id', 'brand_id', 'unit_id'] as $c) {
            $this->assertTrue(Schema::hasColumn('products', $c));
        }
    }

    public function test_brand_crud(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/brands')->assertInertia(fn (Assert $p) => $p->component('catalog/Lookups'));
        $this->actingAs($u)->post('/brands', ['name' => 'Acme'])->assertRedirect();
        $b = Brand::firstWhere('name', 'Acme');
        $this->actingAs($u)->put("/brands/{$b->id}", ['name' => 'Acme2'])->assertRedirect();
        $this->assertSame('Acme2', $b->fresh()->name);
        $this->actingAs($u)->post('/brands', ['name' => 'Acme2'])->assertSessionHasErrors('name');
        $this->actingAs($u)->delete("/brands/{$b->id}")->assertRedirect();
        $this->assertNull(Brand::find($b->id));
    }

    public function test_unit_and_tax_crud_validate(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/units', ['name' => 'kg'])->assertRedirect();
        $this->assertDatabaseHas('units', ['name' => 'kg']);
        $this->actingAs($u)->post('/taxes', ['name' => 'VAT', 'rate' => 150])->assertSessionHasErrors('rate');
        $this->actingAs($u)->post('/taxes', ['name' => 'VAT', 'rate' => 5])->assertRedirect();
        $this->assertEquals(5, Tax::first()->rate);
    }

    public function test_tax_settings_default_saved_and_read(): void
    {
        $u = User::factory()->create();
        $this->assertSame(['rate' => 0.0, 'inclusive' => false], TaxSettings::default());
        $this->actingAs($u)->get('/settings/tax')->assertInertia(fn (Assert $p) => $p->component('settings/Tax'));
        $this->actingAs($u)->put('/settings/tax', ['rate' => 7.5, 'inclusive' => true])->assertRedirect();
        $this->assertSame(['rate' => 7.5, 'inclusive' => true], TaxSettings::default());
        $this->actingAs($u)->put('/settings/tax', ['rate' => 7.5, 'inclusive' => false]);
        $this->assertFalse(TaxSettings::default()['inclusive']);
        $this->actingAs($u)->put('/settings/tax', ['rate' => -1, 'inclusive' => true])->assertSessionHasErrors('rate');
    }
}
