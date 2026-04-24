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
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique()->comment('اسم الصلاحية (مثل: manage_users)');
            $table->string('display_name')->comment('الاسم المعروض (مثل: إدارة المستخدمين)');
            $table->text('description')->nullable()->comment('وصف الصلاحية');
            $table->string('category')->default('general')->comment('فئة الصلاحية (users, products, settings, etc.)');
            $table->boolean('is_active')->default(true)->comment('هل الصلاحية نشطة');
            $table->timestamps();

            $table->index('category');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
