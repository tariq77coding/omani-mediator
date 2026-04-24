<?php

namespace Database\Seeders;

use App\Models\ProductType;
use Illuminate\Database\Seeder;

class ProductTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'سيارات', 'slug' => 'cars', 'icon' => 'fa-car', 'sort_order' => 1],
            ['name' => 'حيوانات', 'slug' => 'animals', 'icon' => 'fa-paw', 'sort_order' => 2],
            ['name' => 'أجهزة إلكترونية', 'slug' => 'electronics', 'icon' => 'fa-laptop', 'sort_order' => 3],
            ['name' => 'حسابات رقمية', 'slug' => 'digital-accounts', 'icon' => 'fa-user-secret', 'is_digital' => true, 'requires_privacy' => true, 'sort_order' => 4],
            ['name' => 'إكسسوارات', 'slug' => 'accessories', 'icon' => 'fa-gem', 'sort_order' => 5],
            ['name' => 'موضة وأزياء', 'slug' => 'fashion', 'icon' => 'fa-tshirt', 'sort_order' => 6],
            ['name' => 'عقارات', 'slug' => 'real-estate', 'icon' => 'fa-home', 'sort_order' => 7],
            ['name' => 'أخرى', 'slug' => 'other', 'icon' => 'fa-box', 'sort_order' => 99],
        ];

        foreach ($types as $type) {
            ProductType::firstOrCreate(['slug' => $type['slug']], $type);
        }
    }
}
