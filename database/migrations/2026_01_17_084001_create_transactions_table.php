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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_account_id')->nullable()->constrained()->onDelete('cascade');
            
            // نوع العملية
            $table->enum('type', [
                'deposit',      // شحن الحساب
                'withdrawal',   // سحب
                'fee',          // تكلفة (8%)
                'payment',      // دفع (استخدام الرصيد)
                'refund',       // استرجاع
                'adjustment'    // تعديل يدوي
            ])->comment('نوع العملية المالية');
            
            // المبلغ الأصلي (قبل التكاليف)
            $table->decimal('amount', 15, 3)->comment('المبلغ الأصلي');
            
            // المبلغ النهائي (بعد التكاليف)
            $table->decimal('final_amount', 15, 3)->comment('المبلغ النهائي بعد التكاليف');
            
            // التكلفة (8%)
            $table->decimal('fee_amount', 15, 3)->default(0)->comment('مبلغ التكلفة (8%)');
            
            // الرصيد قبل العملية
            $table->decimal('balance_before', 15, 3)->default(0)->comment('الرصيد قبل العملية');
            
            // الرصيد بعد العملية
            $table->decimal('balance_after', 15, 3)->default(0)->comment('الرصيد بعد العملية');
            
            // طريقة الدفع
            $table->enum('payment_method', [
                'bank_transfer',    // تحويل بنكي
                'card',             // بطاقة
                'wallet',           // محفظة إلكترونية
                'manual'            // يدوي
            ])->nullable()->comment('طريقة الدفع');
            
            // رقم المرجع (من الجهة المالية)
            $table->string('reference_number')->nullable()->unique()->comment('رقم المرجع');
            
            // ملاحظات
            $table->text('notes')->nullable()->comment('ملاحظات إضافية');
            
            // حالة العملية
            $table->enum('status', [
                'pending',      // قيد الانتظار
                'completed',    // مكتملة
                'failed',       // فشلت
                'cancelled'     // ملغاة
            ])->default('pending')->comment('حالة العملية');
            
            // من قام بالعملية (للتعديلات اليدوية)
            $table->foreignId('processed_by')->nullable()->constrained('users')->onDelete('set null')->comment('من قام بالعملية');
            
            $table->timestamp('processed_at')->nullable()->comment('تاريخ معالجة العملية');
            
            $table->timestamps();
            
            // فهارس
            $table->index(['user_id', 'type', 'status']);
            $table->index(['type', 'status', 'created_at']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
