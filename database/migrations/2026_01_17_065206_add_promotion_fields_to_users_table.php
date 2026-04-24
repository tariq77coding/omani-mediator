<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // معلومات الترقية
            $table->string('promotion_status')->nullable()->after('account_type')->default(null); // pending, approved, rejected
            $table->timestamp('promotion_requested_at')->nullable()->after('promotion_status');
            $table->timestamp('promotion_approved_at')->nullable()->after('promotion_requested_at');
            $table->foreignId('promotion_approved_by')->nullable()->after('promotion_approved_at')->constrained('users')->onDelete('set null');
            $table->text('promotion_reason')->nullable()->after('promotion_approved_by'); // سبب طلب الترقية
            $table->text('promotion_rejection_reason')->nullable()->after('promotion_reason'); // سبب الرفض
            $table->integer('promotion_score')->default(0)->after('promotion_rejection_reason'); // نقاط الترقية
            $table->json('promotion_criteria')->nullable()->after('promotion_score'); // معايير الترقية
            
            // معلومات الترقية التلقائية
            $table->boolean('auto_promotion_enabled')->default(false)->after('promotion_criteria');
            $table->timestamp('last_promotion_check_at')->nullable()->after('auto_promotion_enabled');
            
            // فهارس
            $table->index('promotion_status');
            $table->index('promotion_score');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['promotion_approved_by']);
            $table->dropColumn([
                'promotion_status',
                'promotion_requested_at',
                'promotion_approved_at',
                'promotion_approved_by',
                'promotion_reason',
                'promotion_rejection_reason',
                'promotion_score',
                'promotion_criteria',
                'auto_promotion_enabled',
                'last_promotion_check_at',
            ]);
        });
    }
};
