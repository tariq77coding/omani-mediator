<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('admin_promotion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->onDelete('cascade')->comment('المدير الذي طلب الترقية');
            $table->foreignId('target_user_id')->constrained('users')->onDelete('cascade')->comment('المستخدم المراد ترقيته');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending')->comment('حالة الطلب');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null')->comment('المدير الذي وافق على الطلب');
            $table->text('reason')->nullable()->comment('سبب الترقية');
            $table->text('rejection_reason')->nullable()->comment('سبب الرفض');
            $table->timestamp('approved_at')->nullable()->comment('تاريخ الموافقة');
            $table->timestamp('rejected_at')->nullable()->comment('تاريخ الرفض');
            $table->timestamps();
            $table->softDeletes();

            $table->index('requested_by');
            $table->index('target_user_id');
            $table->index('status');
            $table->index('approved_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_promotion_requests');
    }
};
