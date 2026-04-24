<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! Auth::check()) {
            abort(401, 'يجب تسجيل الدخول أولاً');
        }

        $user = Auth::user();

        // مدير الموقع لديه جميع الصلاحيات
        if ($user->isSiteAdmin()) {
            return $next($request);
        }

        // التحقق من الصلاحية
        if (! $user->hasPermission($permission)) {
            abort(403, "غير مصرح لك بالوصول. الصلاحية المطلوبة: {$permission}");
        }

        return $next($request);
    }
}
