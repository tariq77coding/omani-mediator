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
        Schema::create('product_featured_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name')->comment('اسم الفترة (مثال: أسبوع، أسبوعين، شهر)');
            $table->string('slug')->unique()->comment('رابط فريد للفترة');
            $table->integer('duration_days')->comment('مدة الفترة بالأيام');
            $table->decimal('price', 10, 3)->comment('سعر الفترة');
            $table->text('description')->nullable()->comment('وصف الفترة');
            $table->boolean('is_active')->default(true)->comment('حالة الفترة (نشطة/غير نشطة)');
            $table->integer('sort_order')->default(0)->comment('ترتيب العرض');
            $table->timestamps();

            $table->index('is_active');
            $table->index('sort_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_featured_periods');
    }
};
