<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driverName = DB::connection()->getDriverName();

        if ($driverName === 'sqlite') {
            // SQLite لا يدعم تعديل ENUM مباشرة، نستخدم طريقة بديلة
            // في SQLite، account_type هو string، لذا لا نحتاج لتعديل شيء
            // فقط نتأكد من أن القيم الجديدة مقبولة في التطبيق
            return;
        }

        // MySQL/MariaDB - تعديل enum account_type لإضافة site_admin
        if (in_array($driverName, ['mysql', 'mariadb'])) {
            DB::statement("ALTER TABLE users MODIFY COLUMN account_type ENUM('normal', 'assistant', 'admin', 'site_admin') DEFAULT 'normal'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driverName = DB::connection()->getDriverName();

        if ($driverName === 'sqlite') {
            // SQLite لا يحتاج rollback
            return;
        }

        // MySQL/MariaDB - إزالة site_admin من enum
        if (in_array($driverName, ['mysql', 'mariadb'])) {
            DB::statement("ALTER TABLE users MODIFY COLUMN account_type ENUM('normal', 'assistant', 'admin') DEFAULT 'normal'");
        }
    }
};
