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
        Schema::create('product_featured', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade')->comment('المنتج المرتبط');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade')->comment('المستخدم الذي قام بالتفعيل');
            $table->foreignId('period_id')->constrained('product_featured_periods')->onDelete('restrict')->comment('الفترة المختارة');
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->onDelete('set null')->comment('المعاملة المالية المرتبطة');
            $table->timestamp('activated_at')->comment('تاريخ تفعيل الميزة');
            $table->timestamp('expires_at')->comment('تاريخ انتهاء الميزة');
            $table->boolean('is_active')->default(true)->comment('حالة الميزة (نشطة/منتهية)');
            $table->decimal('price_paid', 10, 3)->comment('السعر المدفوع');
            $table->timestamps();

            $table->index('product_id');
            $table->index('user_id');
            $table->index('period_id');
            $table->index('is_active');
            $table->index('expires_at');
            $table->index('activated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_featured');
    }
};
