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
        Schema::create('digital_product_credentials', function (Blueprint $table) {
            $table->id();

            // ربط بالبائع (التاجر)
            $table->foreignId('user_id')
                ->constrained('users')
                ->onDelete('cascade')
                ->comment('معرّف البائع/التاجر');

            // ربط بالمنتج
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('cascade')
                ->unique()
                ->comment('معرّف المنتج الرقمي');

            // بيانات الحساب المشفرة
            $table->text('email')->comment('البريد الإلكتروني مشفر');
            $table->text('password')->comment('كلمة المرور مشفرة');

            // بيانات المشتري (بعد البيع)
            $table->foreignId('buyer_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict')
                ->comment('معرّف المشتري (يُملأ بعد البيع)');

            // تتبع التعديلات
            $table->timestamp('edited_at')
                ->nullable()
                ->comment('تاريخ آخر تعديل (تُظهر علامة التعديل لمدة 6 ساعات)');

            // تتبع البيع
            $table->timestamp('sold_at')
                ->nullable()
                ->comment('تاريخ البيع (بعد البيع يتم تعطيل التعديل)');

            $table->boolean('is_sold')
                ->default(false)
                ->comment('هل تم بيع المنتج؟');

            $table->timestamps();

            // فهارس للأداء
            $table->index(['user_id', 'is_sold']);
            $table->index(['buyer_id', 'is_sold']);
            $table->index(['product_id']);
            $table->index(['is_sold', 'sold_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('digital_product_credentials');
    }
};
