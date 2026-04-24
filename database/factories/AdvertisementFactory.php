<?php

namespace Database\Factories;

use App\Models\Advertisement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Advertisement>
 */
class AdvertisementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $linkableType = $this->faker->randomElement([null, Product::class, User::class]);
        $linkableId = null;

        if ($linkableType === Product::class) {
            $linkableId = Product::factory()->create()->id;
        } elseif ($linkableType === User::class) {
            $linkableId = User::factory()->create()->id;
        }

        return [
            'title' => $this->faker->sentence(3),
            'description' => $this->faker->paragraph(),
            'image' => 'advertisements/'.$this->faker->image('public/storage/advertisements', 800, 600, null, false),
            'linkable_type' => $linkableType,
            'linkable_id' => $linkableId,
            'is_active' => $this->faker->boolean(80),
            'sort_order' => $this->faker->numberBetween(0, 100),
            'start_date' => $this->faker->optional()->dateTimeBetween('-1 month', '+1 month'),
            'end_date' => $this->faker->optional()->dateTimeBetween('now', '+2 months'),
        ];
    }
}
