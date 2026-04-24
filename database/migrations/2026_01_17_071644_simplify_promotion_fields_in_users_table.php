<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // إزالة الحقول غير الضرورية
            $table->dropForeign(['promotion_approved_by']);
            $table->dropIndex(['promotion_status']);
            $table->dropIndex(['promotion_score']);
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

            // إضافة الحقول المبسطة الجديدة
            $table->timestamp('promoted_at')->nullable()->after('account_type'); // تاريخ الترقية
            $table->foreignId('promoted_by')->nullable()->after('promoted_at')->constrained('users')->onDelete('set null'); // من قام بالترقية
            $table->text('promotion_notes')->nullable()->after('promoted_by'); // ملاحظات داخلية (اختياري)
            $table->integer('promotion_score')->nullable()->after('promotion_notes'); // نقاط (اختياري)
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // إزالة الحقول الجديدة
            $table->dropForeign(['promoted_by']);
            $table->dropColumn([
                'promoted_at',
                'promoted_by',
                'promotion_notes',
            ]);
            
            // استعادة الحقول القديمة (إذا أردت التراجع)
            $table->string('promotion_status')->nullable()->after('account_type')->default(null);
            $table->timestamp('promotion_requested_at')->nullable()->after('promotion_status');
            $table->timestamp('promotion_approved_at')->nullable()->after('promotion_requested_at');
            $table->foreignId('promotion_approved_by')->nullable()->after('promotion_approved_at')->constrained('users')->onDelete('set null');
            $table->text('promotion_reason')->nullable()->after('promotion_approved_by');
            $table->text('promotion_rejection_reason')->nullable()->after('promotion_reason');
            $table->json('promotion_criteria')->nullable()->after('promotion_score');
            $table->boolean('auto_promotion_enabled')->default(false)->after('promotion_criteria');
            $table->timestamp('last_promotion_check_at')->nullable()->after('auto_promotion_enabled');
            $table->index('promotion_status');
            $table->index('promotion_score');
        });
    }
};
