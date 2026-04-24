<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // صاحب المنتج
            $table->foreignId('product_type_id')->constrained()->onDelete('cascade'); // نوع المنتج
            
            // معلومات المنتج الأساسية
            $table->string('name'); // اسم المنتج
            $table->string('slug')->unique(); // رابط مختصر
            $table->text('description')->nullable(); // وصف مختصر
            $table->text('full_description')->nullable(); // وصف تفصيلي
            $table->decimal('price', 10, 3); // السعر (3 خانات عشرية للريال العماني)
            $table->decimal('old_price', 10, 3)->nullable(); // السعر القديم للخصومات
            
            // للمنتجات الرقمية (حسابات)
            $table->text('digital_credentials')->nullable(); // بيانات الحساب مشفرة
            $table->boolean('is_private')->default(false); // منتج سري
            
            // حالة المنتج
            $table->enum('status', ['draft', 'pending', 'active', 'sold', 'hidden'])->default('draft');
            $table->boolean('is_featured')->default(false); // منتج مميز
            $table->boolean('is_premium')->default(false); // منتج بريميوم (أكثر من 3 صور)
            
            // إحصائيات
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('favorites_count')->default(0);
            
            // معلومات إضافية
            $table->string('location')->nullable(); // الموقع
            $table->string('condition')->nullable(); // الحالة (جديد، مستعمل)
            $table->json('specifications')->nullable(); // مواصفات إضافية
            
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable(); // تاريخ انتهاء العرض
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index(['status', 'product_type_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
