<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductFeatured;
use App\Models\ProductFeaturedPeriod;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductFeatured>
 */
class ProductFeaturedFactory extends Factory
{
    protected $model = ProductFeatured::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $period = ProductFeaturedPeriod::factory()->create();
        $activatedAt = now();
        $expiresAt = $activatedAt->copy()->addDays($period->duration_days);

        return [
            'product_id' => Product::factory(),
            'user_id' => User::factory(),
            'period_id' => $period->id,
            'transaction_id' => Transaction::factory(),
            'activated_at' => $activatedAt,
            'expires_at' => $expiresAt,
            'is_active' => true,
            'price_paid' => $period->price,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subDay(),
            'is_active' => false,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->addDays(7),
            'is_active' => true,
        ]);
    }
}
