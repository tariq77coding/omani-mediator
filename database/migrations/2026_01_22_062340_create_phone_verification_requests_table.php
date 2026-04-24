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
        Schema::create('phone_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade')->comment('المستخدم الذي طلب إضافة رقم الجوال');
            $table->string('phone')->comment('رقم الجوال المطلوب (بدون +968)');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->comment('حالة الطلب');
            $table->text('rejection_reason')->nullable()->comment('سبب الرفض إن وجد');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->onDelete('set null')->comment('المدير الذي راجع الطلب');
            $table->timestamp('reviewed_at')->nullable()->comment('تاريخ المراجعة');
            $table->text('notes')->nullable()->comment('ملاحظات إضافية');
            $table->timestamps();

            $table->index('status');
            $table->index('user_id');
            $table->index('reviewed_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('phone_verification_requests');
    }
};
