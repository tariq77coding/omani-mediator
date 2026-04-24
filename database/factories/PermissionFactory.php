<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Permission>
 */
class PermissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->slug();

        return [
            'name' => $name,
            'display_name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'category' => fake()->randomElement(['users', 'products', 'permissions', 'complaints', 'financial', 'settings', 'reports']),
            'is_active' => true,
        ];
    }
}
