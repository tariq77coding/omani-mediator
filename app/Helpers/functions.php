<?php

use App\Helpers\AssetHelper;

if (! function_exists('asset_versioned')) {
    /**
     * إضافة رقم إصدار تلقائي للملفات الثابتة
     * يستخدم وقت التعديل كرقم إصدار لضمان تحميل النسخ الجديدة
     *
     * @param  string  $path  مسار الملف النسبي من public
     * @param  string  $method  طريقة إضافة النسخة: 'time' (افتراضي), 'hash', 'config'
     * @return string المسار مع query string للنسخة
     */
    function asset_versioned(string $path, string $method = 'time'): string
    {
        return match ($method) {
            'hash' => AssetHelper::versionedHash($path),
            'config' => AssetHelper::versionedConfig($path),
            default => AssetHelper::versioned($path),
        };
    }
}
