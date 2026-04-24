<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // الشاكي
            $table->foreignId('complained_against_user_id')->nullable()->constrained('users')->onDelete('set null'); // المشتكي إليه
            $table->foreignId('product_id')->nullable()->constrained()->onDelete('set null'); // المنتج المشتكى عليه
            $table->string('subject'); // موضوع الشكوى
            $table->text('description'); // وصف تفصيلي للشكوى
            $table->enum('status', ['pending', 'in_progress', 'resolved', 'rejected'])->default('pending'); // حالة الشكوى
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium'); // الأولوية
            $table->foreignId('resolved_by')->nullable()->constrained('users')->onDelete('set null'); // من قام بحل الشكوى
            $table->timestamp('resolved_at')->nullable(); // تاريخ الحل
            $table->text('resolution_notes')->nullable(); // ملاحظات الحل
            $table->text('admin_notes')->nullable(); // ملاحظات الإدارة
            $table->timestamps();
            $table->softDeletes();

            // Indexes for better performance
            $table->index('status');
            $table->index('priority');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};