<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PhoneNumberService;
use App\Services\VerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsAppAuthController extends Controller
{
    public function __construct(
        protected VerificationService $verificationService,
        protected PhoneNumberService $phoneNumberService,
        protected AccountService $accountService
    ) {}

    /**
     * عرض صفحة تسجيل الدخول/التسجيل عبر واتساب (صفحة موحدة)
     */
    public function showForm()
    {
        return view('auth.whatsapp-auth');
    }

    /**
     * إرسال رمز التحقق عبر واتساب
     * البحث في قاعدة البيانات:
     * - إذا كان الحساب موجوداً: إرسال الرمز فقط (لا يحتاج اسم)
     * - إذا كان الرقم جديداً: إرسال الرمز + طلب الاسم لإنشاء حساب جديد
     */
    public function sendCode(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]+$/', 'min:8', 'max:20'],
        ], [
            'phone.required' => 'رقم الهاتف مطلوب',
            'phone.regex' => 'رقم الهاتف يجب أن يحتوي على أرقام فقط',
            'phone.min' => 'رقم الهاتف يجب أن يكون 8 أرقام على الأقل',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 20 حرفاً',
        ]);

        try {
            return DB::transaction(function () use ($validated) {
                // البحث عن مستخدم برقم الهاتف
                $user = User::where('phone', $validated['phone'])->first();

                if (! $user) {
                    // رقم جديد - نحتاج لإنشاء حساب مؤقت فقط لإرسال الرمز
                    // سيتم إنشاء الحساب الحقيقي بعد التحقق من الرمز وإدخال الاسم
                    $user = User::create([
                        'name' => 'مستخدم واتساب', // اسم مؤقت، سيتم تحديثه بعد التحقق
                        'phone' => $validated['phone'],
                        'email' => 'temp_'.Str::random(16).'@whatsapp.temp',
                        'password' => bcrypt(Str::random(32)),
                        'account_type' => 'normal',
                        'email_verified_at' => null,
                    ]);

                    // حفظ علامة أن هذا حساب جديد (سيحتاج اسم)
                    session([
                        'whatsapp_phone' => $validated['phone'],
                        'whatsapp_is_new' => true,
                        'whatsapp_temp_user_id' => $user->id, // حفظ معرف المستخدم المؤقت
                    ]);
                } else {
                    // حساب موجود - حفظ علامة أن هذا تسجيل دخول (لا يحتاج اسم)
                    session([
                        'whatsapp_phone' => $validated['phone'],
                        'whatsapp_is_new' => false,
                    ]);
                }

                // إرسال رمز التحقق
                $this->verificationService->sendPhoneVerificationCode($user, $validated['phone']);

                return response()->json([
                    'success' => true,
                    'message' => 'تم إرسال رمز التحقق عبر واتساب إلى رقم هاتفك',
                    'is_new' => session('whatsapp_is_new', false),
                ]);
            });
        } catch (\Exception $e) {
            Log::error('WhatsApp send code error', [
                'phone' => $validated['phone'] ?? 'N/A',
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * التحقق من الرمز وتفعيل الحساب/تسجيل الدخول
     * إذا كان حساب جديد - نفعله ونكمل البيانات
     * إذا كان موجوداً - نسجل دخول فقط
     */
    public function verify(Request $request): \Illuminate\Http\JsonResponse|RedirectResponse
    {
        $phone = session('whatsapp_phone');
        $isNew = session('whatsapp_is_new', false);

        // قواعد التحقق الديناميكية
        $rules = [
            'code' => ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/'],
        ];

        $messages = [
            'code.required' => 'رمز التحقق مطلوب',
            'code.size' => 'رمز التحقق يجب أن يكون 6 أرقام بالضبط',
            'code.regex' => 'رمز التحقق يجب أن يحتوي على أرقام فقط',
        ];

        // إذا كان حساب جديد، الاسم مطلوب
        if ($isNew) {
            $rules['name'] = ['required', 'string', 'min:2', 'max:255'];
            $messages['name.required'] = 'الاسم مطلوب لإنشاء حساب جديد';
            $messages['name.min'] = 'الاسم يجب أن يكون حرفين على الأقل';
            $messages['name.max'] = 'الاسم يجب ألا يتجاوز 255 حرفاً';
        }

        $validated = $request->validate($rules, $messages);

        if (! $phone) {
            return response()->json([
                'success' => false,
                'message' => 'انتهت صلاحية الجلسة. يرجى إعادة المحاولة',
            ], 400);
        }

        try {
            return DB::transaction(function () use ($phone, $isNew, $validated, $request) {
                // البحث عن المستخدم
                if ($isNew) {
                    // حساب جديد - البحث عن الحساب المؤقت باستخدام ID المحفوظ في الجلسة
                    $tempUserId = session('whatsapp_temp_user_id');
                    if ($tempUserId) {
                        $user = User::where('id', $tempUserId)
                            ->where('phone', $phone)
                            ->where('email', 'like', 'temp_%@whatsapp.temp')
                            ->first();
                    } else {
                        // Fallback: البحث برقم الهاتف فقط
                        $user = User::where('phone', $phone)
                            ->where('email', 'like', 'temp_%@whatsapp.temp')
                            ->first();
                    }
                } else {
                    // حساب موجود - البحث عن الحساب العادي
                    $user = User::where('phone', $phone)
                        ->where('email', 'not like', 'temp_%@whatsapp.temp')
                        ->first();
                }

                if (! $user) {
                    return response()->json([
                        'success' => false,
                        'message' => 'المستخدم غير موجود. يرجى إعادة طلب الرمز',
                    ], 404);
                }

                // التحقق من الرمز
                $verified = $this->verificationService->verifyPhoneCode($user, $validated['code']);

                if (! $verified) {
                    // إذا كان حساب جديد وفشل التحقق - حذف الحساب المؤقت
                    if ($isNew && $user->email && str_contains($user->email, '@whatsapp.temp')) {
                        $user->delete();
                        session()->forget(['whatsapp_temp_user_id']);
                    }

                    return response()->json([
                        'success' => false,
                        'message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية',
                    ], 400);
                }

                // إذا كان حساب جديد - نفعله ونكمل البيانات بالاسم
                if ($isNew) {
                    // التحقق من وجود الاسم (يجب أن يكون موجوداً من الـ validation)
                    $name = $validated['name'] ?? null;
                    
                    if (! $name || strlen(trim($name)) < 2) {
                        return response()->json([
                            'success' => false,
                            'message' => 'الاسم مطلوب لإنشاء حساب جديد (حرفين على الأقل)',
                        ], 400);
                    }

                    // إنشاء بريد إلكتروني فريد
                    do {
                        $email = 'whatsapp_'.Str::random(16).'@whatsapp.user';
                    } while (User::where('email', $email)->exists());

                    // إنشاء صورة افتراضية (لوجو واتساب)
                    $defaultPhotoPath = $this->createDefaultWhatsAppProfilePhoto($user);

                    // تحديث بيانات المستخدم بالاسم الحقيقي
                    $user->update([
                        'name' => trim($name),
                        'email' => $email,
                        'phone_verified_at' => now(),
                        'profile_photo_path' => $defaultPhotoPath,
                    ]);

                    // إنشاء حساب مالي
                    try {
                        $this->accountService->getOrCreateAccount($user);
                    } catch (\Exception $e) {
                        Log::warning('Failed to create account for WhatsApp user', [
                            'user_id' => $user->id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    Log::info('WhatsApp new account activated', [
                        'user_id' => $user->id,
                        'phone' => $phone,
                        'name' => $name,
                    ]);
                } else {
                    // حساب موجود - تحديث وقت التحقق من الهاتف فقط
                    $user->update([
                        'phone_verified_at' => now(),
                    ]);

                    Log::info('WhatsApp login successful', [
                        'user_id' => $user->id,
                        'phone' => $phone,
                    ]);
                }

                // تسجيل الدخول
                Auth::login($user, $request->boolean('remember', true));
                request()->session()->regenerate();

                // حذف البيانات من الجلسة
                session()->forget(['whatsapp_phone', 'whatsapp_is_new', 'whatsapp_temp_user_id']);

                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => $isNew ? 'تم إنشاء الحساب وتسجيل الدخول بنجاح' : 'تم تسجيل الدخول بنجاح',
                        'redirect' => route('dashboard'),
                    ]);
                }

                return redirect()->route('dashboard');
            });
        } catch (\Exception $e) {
            Log::error('WhatsApp verify error', [
                'phone' => $phone ?? 'N/A',
                'is_new' => $isNew,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * إنشاء صورة افتراضية للملف الشخصي (لوجو واتساب)
     */
    protected function createDefaultWhatsAppProfilePhoto(User $user): string
    {
        try {
            // إنشاء SVG بسيط كلوجو واتساب
            $svg = '<?xml version="1.0" encoding="UTF-8"?>
<svg width="200" height="200" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <linearGradient id="whatsappGradient" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:#25D366;stop-opacity:1" />
      <stop offset="100%" style="stop-color:#128C7E;stop-opacity:1" />
    </linearGradient>
  </defs>
  <rect width="200" height="200" rx="100" fill="url(#whatsappGradient)"/>
  <path d="M100 50 C75 50 55 70 55 95 C55 105 58 115 63 123 L55 145 L77 137 C85 142 92 145 100 145 C125 145 145 125 145 100 C145 75 125 50 100 50 Z" fill="white" opacity="0.9"/>
  <path d="M85 110 L95 100 L85 90 L95 100 L105 90 L95 100 L85 110 Z" fill="url(#whatsappGradient)"/>
  <circle cx="100" cy="100" r="60" fill="none" stroke="white" stroke-width="2" opacity="0.3"/>
</svg>';

            // حفظ SVG كملف
            $filename = 'profile-photos/whatsapp_'.Str::uuid().'.svg';
            Storage::disk('public')->put($filename, $svg);

            return $filename;
        } catch (\Exception $e) {
            Log::warning('Failed to create default WhatsApp profile photo', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            // في حالة الفشل، نرجع null (سيستخدم النظام الصورة الافتراضية)
            return null;
        }
    }
}
