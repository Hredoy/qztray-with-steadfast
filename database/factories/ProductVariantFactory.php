<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::create(['name' => fake()->unique()->words(2, true)])->id,
            'variant_name' => fake()->word(),
            'sku' => fake()->unique()->bothify('SKU-####??'),
            'cost_price' => 0,
            'sale_price' => 100,
            'stock' => 0,
        ];
    }
}
