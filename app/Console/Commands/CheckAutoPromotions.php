<?php

namespace App\Console\Commands;

use App\Services\PromotionService;
use Illuminate\Console\Command;

class CheckAutoPromotions extends Command
{
    protected $signature = 'promotions:check-auto';

    protected $description = 'التحقق من المستخدمين المؤهلين للترقية التلقائية وتطبيق الترقيات';

    public function handle(PromotionService $promotionService): int
    {
        $this->info('بدء التحقق من الترقيات التلقائية...');

        $promoted = $promotionService->checkAndPromoteAllEligibleUsers();

        if (empty($promoted)) {
            $this->info('لا يوجد مستخدمون مؤهلون للترقية في الوقت الحالي.');
            return Command::SUCCESS;
        }

        $this->info("تم ترقية " . count($promoted) . " مستخدم:");

        foreach ($promoted as $promotion) {
            $this->line("- {$promotion['user_name']} (ID: {$promotion['user_id']}) تم ترقيته إلى: {$promotion['promoted_to']} (النقاط: {$promotion['score']})");
        }

        $this->newLine();
        $this->info('تم الانتهاء من عملية الترقيات التلقائية.');

        return Command::SUCCESS;
    }
}
