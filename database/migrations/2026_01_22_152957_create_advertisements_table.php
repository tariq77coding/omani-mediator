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
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->string('title')->comment('عنوان الإعلان');
            $table->text('description')->nullable()->comment('تفاصيل الإعلان');
            $table->string('image')->nullable()->comment('صورة الإعلان');
            $table->string('linkable_type')->nullable()->comment('نوع الجدول المرتبط (مثل: Product, User)');
            $table->unsignedBigInteger('linkable_id')->nullable()->comment('معرف السجل المرتبط');
            $table->boolean('is_active')->default(true)->comment('حالة الإعلان (نشط/غير نشط)');
            $table->integer('sort_order')->default(0)->comment('ترتيب العرض');
            $table->timestamp('start_date')->nullable()->comment('تاريخ بداية العرض');
            $table->timestamp('end_date')->nullable()->comment('تاريخ نهاية العرض');
            $table->timestamps();
            $table->softDeletes();

            $table->index('linkable_type');
            $table->index('linkable_id');
            $table->index(['linkable_type', 'linkable_id']);
            $table->index('is_active');
            $table->index('sort_order');
            $table->index('start_date');
            $table->index('end_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
