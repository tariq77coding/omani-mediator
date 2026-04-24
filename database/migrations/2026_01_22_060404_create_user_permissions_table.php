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
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('permission_id')->constrained('permissions')->onDelete('cascade');
            $table->boolean('granted')->default(true)->comment('true = منح الصلاحية, false = سحب الصلاحية');
            $table->foreignId('granted_by')->nullable()->constrained('users')->onDelete('set null')->comment('المستخدم الذي منح/سحب الصلاحية');
            $table->text('notes')->nullable()->comment('ملاحظات حول الصلاحية');
            $table->timestamps();

            $table->unique(['user_id', 'permission_id'], 'user_permission_unique');
            $table->index('granted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};
