<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            // إدارة المستخدمين
            [
                'name' => 'manage_users',
                'display_name' => 'إدارة المستخدمين',
                'description' => 'القدرة على عرض وتعديل وإدارة المستخدمين',
                'category' => 'users',
                'is_active' => true,
            ],
            [
                'name' => 'create_users',
                'display_name' => 'إنشاء مستخدمين',
                'description' => 'القدرة على إنشاء حسابات مستخدمين جديدة',
                'category' => 'users',
                'is_active' => true,
            ],
            [
                'name' => 'edit_users',
                'display_name' => 'تعديل المستخدمين',
                'description' => 'القدرة على تعديل معلومات المستخدمين',
                'category' => 'users',
                'is_active' => true,
            ],
            [
                'name' => 'delete_users',
                'display_name' => 'حذف المستخدمين',
                'description' => 'القدرة على حذف حسابات المستخدمين',
                'category' => 'users',
                'is_active' => true,
            ],

            // إدارة الصلاحيات
            [
                'name' => 'manage_permissions',
                'display_name' => 'إدارة الصلاحيات',
                'description' => 'القدرة على إدارة الصلاحيات والأدوار',
                'category' => 'permissions',
                'is_active' => true,
            ],
            [
                'name' => 'grant_permissions',
                'display_name' => 'منح الصلاحيات',
                'description' => 'القدرة على منح الصلاحيات للمستخدمين',
                'category' => 'permissions',
                'is_active' => true,
            ],
            [
                'name' => 'revoke_permissions',
                'display_name' => 'سحب الصلاحيات',
                'description' => 'القدرة على سحب الصلاحيات من المستخدمين',
                'category' => 'permissions',
                'is_active' => true,
            ],

            // إدارة المنتجات
            [
                'name' => 'manage_products',
                'display_name' => 'إدارة المنتجات',
                'description' => 'القدرة على إدارة جميع المنتجات',
                'category' => 'products',
                'is_active' => true,
            ],
            [
                'name' => 'approve_products',
                'display_name' => 'الموافقة على المنتجات',
                'description' => 'القدرة على الموافقة على المنتجات المعلقة',
                'category' => 'products',
                'is_active' => true,
            ],
            [
                'name' => 'reject_products',
                'display_name' => 'رفض المنتجات',
                'description' => 'القدرة على رفض المنتجات',
                'category' => 'products',
                'is_active' => true,
            ],

            // إدارة الشكاوى
            [
                'name' => 'manage_complaints',
                'display_name' => 'إدارة الشكاوى',
                'description' => 'القدرة على إدارة ومعالجة الشكاوى',
                'category' => 'complaints',
                'is_active' => true,
            ],

            // إدارة المالية
            [
                'name' => 'manage_financial',
                'display_name' => 'إدارة المالية',
                'description' => 'القدرة على إدارة المعاملات المالية',
                'category' => 'financial',
                'is_active' => true,
            ],

            // إدارة الإعدادات
            [
                'name' => 'manage_settings',
                'display_name' => 'إدارة الإعدادات',
                'description' => 'القدرة على تعديل إعدادات النظام',
                'category' => 'settings',
                'is_active' => true,
            ],

            // عرض التقارير
            [
                'name' => 'view_reports',
                'display_name' => 'عرض التقارير',
                'description' => 'القدرة على عرض التقارير والإحصائيات',
                'category' => 'reports',
                'is_active' => true,
            ],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name']],
                $permission
            );
        }
    }
}
