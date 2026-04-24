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
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            
            // نوع التوثيق
            $table->enum('type', [
                'email',    // توثيق البريد الإلكتروني
                'phone',    // توثيق الهاتف (SMS)
                'payment'   // توثيق الدفع
            ])->comment('نوع التوثيق');
            
            // الرمز أو الرابط
            $table->string('code')->nullable()->comment('رمز التحقق (للهاتف)');
            $table->string('token')->unique()->nullable()->comment('رمز فريد للبريد الإلكتروني');
            
            // الحالة
            $table->enum('status', [
                'pending',      // قيد الانتظار
                'verified',     // تم التحقق
                'expired',      // منتهي الصلاحية
                'used'          // مستخدم
            ])->default('pending')->comment('حالة الرمز');
            
            // عدد المحاولات
            $table->unsignedTinyInteger('attempts')->default(0)->comment('عدد محاولات التحقق');
            
            // تاريخ انتهاء الصلاحية
            $table->timestamp('expires_at')->comment('تاريخ انتهاء الصلاحية');
            
            // تاريخ التحقق
            $table->timestamp('verified_at')->nullable()->comment('تاريخ التحقق');
            
            $table->timestamps();
            
            // فهارس
            $table->index(['user_id', 'type', 'status']);
            $table->index(['code', 'status']);
            $table->index('token');
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
    }
};
