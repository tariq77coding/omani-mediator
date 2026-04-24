<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            
            // نوع الاشتراك
            $table->enum('plan', ['free', 'basic', 'premium', 'business'])->default('free');
            
            // الصلاحيات
            $table->integer('max_products')->default(5); // الحد الأقصى للمنتجات
            $table->integer('max_images_per_product')->default(3); // الحد الأقصى للصور
            $table->boolean('can_post_private')->default(false); // نشر منتجات سرية
            $table->boolean('can_feature_products')->default(false); // تمييز المنتجات
            $table->boolean('can_view_analytics')->default(false); // عرض الإحصائيات
            $table->boolean('priority_support')->default(false); // دعم أولوية
            
            // معلومات الاشتراك
            $table->decimal('price_paid', 10, 3)->default(0); // المبلغ المدفوع
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_renew')->default(false);
            
            $table->timestamps();
            
            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_subscriptions');
    }
};
