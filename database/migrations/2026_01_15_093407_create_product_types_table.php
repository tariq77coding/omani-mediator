<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_types', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // اسم النوع (سيارات، حيوانات، أجهزة، حسابات رقمية)
            $table->string('slug')->unique(); // رابط مختصر
            $table->text('description')->nullable(); // وصف النوع
            $table->string('icon')->nullable(); // أيقونة النوع
            $table->boolean('is_digital')->default(false); // هل هو منتج رقمي (حسابات)
            $table->boolean('requires_privacy')->default(false); // يتطلب خصوصية
            $table->integer('max_free_images')->default(3); // الحد الأقصى للصور المجانية
            $table->boolean('is_active')->default(true); // مفعل أو لا
            $table->integer('sort_order')->default(0); // ترتيب العرض
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_types');
    }
};
