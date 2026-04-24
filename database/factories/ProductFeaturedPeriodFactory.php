<?php

namespace Database\Factories;

use App\Models\ProductFeaturedPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductFeaturedPeriod>
 */
class ProductFeaturedPeriodFactory extends Factory
{
    protected $model = ProductFeaturedPeriod::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement(['أسبوع', 'أسبوعين', 'شهر', 'شهرين', '3 أشهر']);
        $durationDays = match ($name) {
            'أسبوع' => 7,
            'أسبوعين' => 14,
            'شهر' => 30,
            'شهرين' => 60,
            '3 أشهر' => 90,
            default => 7,
        };

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'duration_days' => $durationDays,
            'price' => fake()->randomFloat(3, 5, 100),
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
