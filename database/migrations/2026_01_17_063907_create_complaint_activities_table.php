<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // المستخدم الذي قام بالإجراء
            $table->string('action_type'); // نوع الإجراء: created, updated, status_changed, assigned, resolved, etc.
            $table->string('field_name')->nullable(); // اسم الحقل الذي تم تعديله
            $table->text('old_value')->nullable(); // القيمة القديمة
            $table->text('new_value')->nullable(); // القيمة الجديدة
            $table->text('description')->nullable(); // وصف الإجراء
            $table->json('metadata')->nullable(); // بيانات إضافية
            $table->timestamps();

            // Indexes
            $table->index('complaint_id');
            $table->index('user_id');
            $table->index('action_type');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_activities');
    }
};