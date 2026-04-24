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
        Schema::table('users', function (Blueprint $table) {
            // التحقق من وجود الحقول قبل إضافتها
            if (! Schema::hasColumn('users', 'verification_status')) {
                $table->enum('verification_status', [
                    'unverified',      // غير موثق
                    'email_verified',  // موثق بالبريد
                    'phone_verified',  // موثق بالهاتف
                    'payment_verified', // موثق بالدفع
                    'fully_verified'   // موثق بالكامل
                ])->default('unverified')->after('account_type')->comment('حالة التوثيق');
            }

            if (! Schema::hasColumn('users', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at')->comment('تاريخ توثيق الهاتف');
            }

            if (! Schema::hasColumn('users', 'payment_verified_at')) {
                $table->timestamp('payment_verified_at')->nullable()->after('phone_verified_at')->comment('تاريخ توثيق الدفع');
            }

            if (! Schema::hasColumn('users', 'website')) {
                $table->string('website')->nullable()->after('phone')->comment('رابط الموقع الإلكتروني');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'verification_status',
                'phone_verified_at',
                'payment_verified_at',
                'website',
            ]);
        });
    }
};
