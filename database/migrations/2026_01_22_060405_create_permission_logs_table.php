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
        Schema::create('permission_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade')->comment('المستخدم المتأثر');
            $table->foreignId('permission_id')->nullable()->constrained('permissions')->onDelete('set null')->comment('الصلاحية المتأثرة (null = تغيير نوع الحساب)');
            $table->string('action')->comment('الإجراء (granted, revoked, account_type_changed)');
            $table->string('old_value')->nullable()->comment('القيمة القديمة');
            $table->string('new_value')->nullable()->comment('القيمة الجديدة');
            $table->foreignId('performed_by')->constrained('users')->onDelete('cascade')->comment('المستخدم الذي قام بالإجراء');
            $table->text('notes')->nullable()->comment('ملاحظات إضافية');
            $table->string('ip_address')->nullable()->comment('عنوان IP');
            $table->text('user_agent')->nullable()->comment('معلومات المتصفح');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('performed_by');
            $table->index('action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permission_logs');
    }
};
