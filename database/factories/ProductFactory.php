<?php

namespace Database\Factories;

use App\Models\ProductType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake('ar_SA')->words(3, true);

        return [
            'user_id' => User::factory(),
            'product_type_id' => ProductType::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->randomNumber(5),
            'description' => fake('ar_SA')->sentence(),
            'full_description' => fake('ar_SA')->paragraph(),
            'price' => fake()->randomFloat(3, 1, 1000),
            'old_price' => null,
            'is_private' => false,
            'status' => 'active',
            'is_featured' => false,
            'is_premium' => false,
            'views_count' => fake()->numberBetween(0, 1000),
            'favorites_count' => fake()->numberBetween(0, 100),
            'location' => fake('ar_SA')->city(),
            'condition' => fake()->randomElement(['جديد', 'مستعمل', 'ممتاز']),
            'published_at' => now(),
        ];
    }
}
