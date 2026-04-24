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
        Schema::create('user_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->onDelete('cascade');
            
            // الرصيد الحالي
            $table->decimal('balance', 15, 3)->default(0)->comment('الرصيد الحالي للمستخدم');
            
            // إجمالي المبالغ المحملة (قبل خصم التكاليف)
            $table->decimal('total_deposited', 15, 3)->default(0)->comment('إجمالي المبالغ المحملة');
            
            // إجمالي المبالغ المستخدمة
            $table->decimal('total_used', 15, 3)->default(0)->comment('إجمالي المبالغ المستخدمة');
            
            // إجمالي التكاليف المدفوعة (8%)
            $table->decimal('total_fees_paid', 15, 3)->default(0)->comment('إجمالي التكاليف المدفوعة (8%)');
            
            // حالة الحساب
            $table->boolean('is_active')->default(true)->comment('حالة الحساب (نشط/معطل)');
            
            $table->timestamps();
            
            // فهارس
            $table->index(['user_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_accounts');
    }
};
