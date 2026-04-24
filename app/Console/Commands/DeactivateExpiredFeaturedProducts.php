<?php

namespace App\Console\Commands;

use App\Services\ProductFeaturedService;
use Illuminate\Console\Command;

class DeactivateExpiredFeaturedProducts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'products:deactivate-expired-featured';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'تعطيل المنتجات المميزة المنتهية صلاحيتها تلقائياً';

    /**
     * Execute the console command.
     */
    public function handle(ProductFeaturedService $service): int
    {
        $this->info('بدء التحقق من المنتجات المميزة المنتهية...');

        $count = $service->deactivateExpired();

        if ($count === 0) {
            $this->info('لا توجد منتجات مميزة منتهية الصلاحية.');

            return Command::SUCCESS;
        }

        $this->info("تم تعطيل {$count} منتج مميز منتهي الصلاحية.");

        return Command::SUCCESS;
    }
}
