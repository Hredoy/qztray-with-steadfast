<?php

namespace Database\Factories;

use App\Models\Funder;
use Illuminate\Database\Eloquent\Factories\Factory;

class FunderFactory extends Factory
{
    protected $model = Funder::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'is_owner' => false,
            'return_capital' => true,
            'profit_share_pct' => 0,
            'is_active' => true,
        ];
    }
}
