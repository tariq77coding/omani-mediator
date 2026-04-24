<?php

namespace App\Helpers;

use Illuminate\Support\Facades\File;

class AssetHelper
{
    /**
     * إضافة رقم إصدار تلقائي للملفات الثابتة بناءً على وقت التعديل
     * هذا يضمن تحميل النسخ الجديدة عند كل تحديث
     *
     * @param  string  $path  مسار الملف النسبي من public
     * @return string المسار مع query string للنسخة
     */
    public static function versioned(string $path): string
    {
        $publicPath = public_path($path);

        // إذا كان الملف موجوداً، استخدم وقت التعديل كرقم إصدار
        if (File::exists($publicPath)) {
            $version = File::lastModified($publicPath);
        } else {
            // إذا لم يكن موجوداً، استخدم رقم إصدار ثابت من config أو timestamp
            $version = config('app.asset_version', time());
        }

        // إضافة query string للنسخة
        $separator = strpos($path, '?') !== false ? '&' : '?';

        return asset($path).$separator.'v='.$version;
    }

    /**
     * إضافة رقم إصدار بناءً على محتوى الملف (hash)
     * أكثر دقة ولكن أبطأ قليلاً
     *
     * @param  string  $path  مسار الملف النسبي من public
     * @return string المسار مع query string للنسخة
     */
    public static function versionedHash(string $path): string
    {
        $publicPath = public_path($path);

        if (File::exists($publicPath)) {
            // استخدام hash من محتوى الملف (أول 8 أحرف)
            $version = substr(md5_file($publicPath), 0, 8);
        } else {
            $version = config('app.asset_version', 'dev');
        }

        $separator = strpos($path, '?') !== false ? '&' : '?';

        return asset($path).$separator.'v='.$version;
    }

    /**
     * إضافة رقم إصدار من ملف .env أو config
     * مفيد عند تحديث جميع الملفات دفعة واحدة
     *
     * @param  string  $path  مسار الملف النسبي من public
     * @return string المسار مع query string للنسخة
     */
    public static function versionedConfig(string $path): string
    {
        $version = config('app.asset_version', date('YmdHis'));
        $separator = strpos($path, '?') !== false ? '&' : '?';

        return asset($path).$separator.'v='.$version;
    }
}
