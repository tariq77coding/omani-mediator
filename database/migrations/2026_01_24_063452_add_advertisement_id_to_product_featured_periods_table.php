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
        Schema::table('product_featured_periods', function (Blueprint $table) {
            $table->foreignId('advertisement_id')->nullable()->after('id')->constrained('advertisements')->onDelete('set null')->comment('الإعلان المرتبط');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_featured_periods', function (Blueprint $table) {
            $table->dropForeign(['advertisement_id']);
            $table->dropColumn('advertisement_id');
        });
    }
};
