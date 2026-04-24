<?php

namespace Database\Seeders;

use App\Models\ProductFeaturedPeriod;
use Illuminate\Database\Seeder;

class ProductFeaturedPeriodSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $periods = [
            [
                'name' => 'أسبوع',
                'slug' => 'week',
                'duration_days' => 7,
                'price' => 10.000,
                'description' => 'إضافة المنتج إلى القائمة المميزة لمدة أسبوع',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'أسبوعين',
                'slug' => 'two-weeks',
                'duration_days' => 14,
                'price' => 18.000,
                'description' => 'إضافة المنتج إلى القائمة المميزة لمدة أسبوعين',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'شهر',
                'slug' => 'month',
                'duration_days' => 30,
                'price' => 35.000,
                'description' => 'إضافة المنتج إلى القائمة المميزة لمدة شهر',
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($periods as $period) {
            ProductFeaturedPeriod::updateOrCreate(
                ['slug' => $period['slug']],
                $period
            );
        }
    }
}
