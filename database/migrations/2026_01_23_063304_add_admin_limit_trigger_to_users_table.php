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
        // تجاوز هذا الترحيل عند استخدام SQLite (للاختبارات)
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // إنشاء دالة للتحقق من عدد المديرين
        DB::unprepared('
            DROP FUNCTION IF EXISTS check_admin_limit;

            CREATE FUNCTION check_admin_limit(exclude_user_id INT)
            RETURNS INT
            DETERMINISTIC
            READS SQL DATA
            BEGIN
                DECLARE admin_count INT;

                SELECT COUNT(*) INTO admin_count
                FROM users
                WHERE account_type = "admin"
                AND (exclude_user_id IS NULL OR id != exclude_user_id);

                RETURN admin_count;
            END
        ');

        // Trigger قبل INSERT - يمنع إضافة مدير إذا كان العدد 2 أو أكثر
        DB::unprepared('
            DROP TRIGGER IF EXISTS before_insert_check_admin_limit;

            CREATE TRIGGER before_insert_check_admin_limit
            BEFORE INSERT ON users
            FOR EACH ROW
            BEGIN
                IF NEW.account_type = "admin" THEN
                    IF check_admin_limit(NULL) >= 2 THEN
                        SIGNAL SQLSTATE "45000"
                        SET MESSAGE_TEXT = "تم الوصول للحد الأقصى من المديرين (2). لا يمكن إضافة مدير جديد.";
                    END IF;
                END IF;
            END
        ');

        // Trigger قبل UPDATE - يمنع ترقية مستخدم إلى مدير إذا كان العدد 2 أو أكثر
        DB::unprepared('
            DROP TRIGGER IF EXISTS before_update_check_admin_limit;

            CREATE TRIGGER before_update_check_admin_limit
            BEFORE UPDATE ON users
            FOR EACH ROW
            BEGIN
                -- إذا كان التحديث يغير account_type إلى admin
                IF NEW.account_type = "admin" AND (OLD.account_type IS NULL OR OLD.account_type != "admin") THEN
                    -- التحقق من عدد المديرين (استثناء المستخدم الحالي إذا كان مديراً بالفعل)
                    IF check_admin_limit(OLD.id) >= 2 THEN
                        SIGNAL SQLSTATE "45000"
                        SET MESSAGE_TEXT = "تم الوصول للحد الأقصى من المديرين (2). لا يمكن ترقية هذا المستخدم إلى مدير.";
                    END IF;
                END IF;
            END
        ');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS before_update_check_admin_limit;');
        DB::unprepared('DROP TRIGGER IF EXISTS before_insert_check_admin_limit;');
        DB::unprepared('DROP FUNCTION IF EXISTS check_admin_limit;');
    }
};
