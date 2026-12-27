<?php

namespace Tests\Feature\Shop;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductOnlineFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superAdmin());
    }

    public function test_staff_can_put_a_product_online(): void
    {
        $p = Product::create(['name' => 'Drop']);
        $this->assertFalse($p->fresh()->show_online);
        $this->assertFalse($p->fresh()->online_preorder);

        $this->put(route('products.update', $p), ['name' => 'Drop', 'show_online' => '1', 'online_preorder' => '1', 'arrival_note' => '2-3 weeks'])
            ->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertTrue($p->show_online);
        $this->assertTrue($p->online_preorder);
        $this->assertSame('2-3 weeks', $p->arrival_note);
    }

    public function test_an_update_without_the_fields_leaves_them_alone(): void
    {
        $p = Product::create(['name' => 'Drop', 'show_online' => true]);
        $this->put(route('products.update', $p), ['name' => 'Drop 2'])->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->show_online);
    }
}
