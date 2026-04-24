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
        Schema::create('service_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('transaction_id')->nullable()->constrained()->onDelete('set null')->comment('عملية الشحن المرتبطة');
            
            // نوع الخدمة
            $table->enum('service_type', [
                'account_verification',     // توثيق الحساب
                'product_marketing',        // تسويق المنتجات
                'entrepreneurship',         // ريادة الأعمال
                'extra_images',             // صور إضافية للمنتجات
                'product_featuring',        // تمييز المنتج
                'priority_support',         // دعم أولوية
                'analytics_access',         // الوصول للإحصائيات
                'custom_service'            // خدمة مخصصة
            ])->comment('نوع الخدمة');
            
            // حالة التفعيل
            $table->boolean('is_active')->default(true)->comment('حالة التفعيل');
            
            // تاريخ البداية
            $table->timestamp('activated_at')->nullable()->comment('تاريخ التفعيل');
            
            // تاريخ الانتهاء (إذا كانت الخدمة مؤقتة)
            $table->timestamp('expires_at')->nullable()->comment('تاريخ انتهاء الخدمة');
            
            // المبلغ المدفوع لهذه الخدمة
            $table->decimal('amount_paid', 15, 3)->default(0)->comment('المبلغ المدفوع');
            
            // التفاصيل (JSON للخدمات المخصصة)
            $table->json('details')->nullable()->comment('تفاصيل إضافية للخدمة');
            
            // ملاحظات
            $table->text('notes')->nullable()->comment('ملاحظات');
            
            // من قام بالتفعيل
            $table->foreignId('activated_by')->nullable()->constrained('users')->onDelete('set null')->comment('من قام بالتفعيل');
            
            $table->timestamps();
            
            // فهارس
            $table->index(['user_id', 'service_type', 'is_active']);
            $table->index(['service_type', 'is_active']);
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_activations');
    }
};
