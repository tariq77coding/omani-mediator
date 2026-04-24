<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PhoneNumberService;
use GuzzleHttp\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function __construct(
        protected PhoneNumberService $phoneNumberService,
        protected AccountService $accountService
    ) {}

    /**
     * إعادة توجيه المستخدم إلى Google OAuth
     */
    public function redirect(): RedirectResponse
    {
        $socialite = Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email']);

        // في بيئة التطوير، تجاهل التحقق من SSL
        if (app()->environment('local')) {
            $socialite->setHttpClient(new Client([
                'verify' => false,
            ]));
        }

        return $socialite->redirect();
    }

    /**
     * معالجة callback من Google OAuth
     */
    public function callback(): RedirectResponse
    {
        try {
            $socialite = Socialite::driver('google');

            // في بيئة التطوير، تجاهل التحقق من SSL
            if (app()->environment('local')) {
                $socialite->setHttpClient(new Client([
                    'verify' => false,
                ]));
            }

            $googleUser = $socialite->user();

            return DB::transaction(function () use ($googleUser) {
                // البحث عن مستخدم موجود برقم Google ID أولاً
                $user = User::where('google_id', $googleUser->getId())->first();

                // إذا لم يوجد برقم Google ID، ابحث عن البريد الإلكتروني
                if (! $user) {
                    $user = User::where('email', $googleUser->getEmail())->first();
                }

                if ($user) {
                    // تحديث بيانات المستخدم الموجود
                    $updateData = [
                        'google_id' => $googleUser->getId(),
                        'name' => $googleUser->getName(),
                        'email' => $googleUser->getEmail(),
                        'email_verified_at' => now(),
                    ];

                    // حفظ رابط صورة Google مباشرة (بدون تحميل)
                    if ($googleUser->getAvatar()) {
                        $updateData['profile_photo_path'] = $googleUser->getAvatar();
                    }

                    $user->update($updateData);
                } else {
                    // إنشاء مستخدم جديد
                    $user = $this->createUserFromGoogle($googleUser);
                }

                // إعادة تحميل المستخدم من قاعدة البيانات للتأكد من الحصول على أحدث البيانات
                $user->refresh();

                // التأكد من أن البريد الإلكتروني موثق (إعادة التحقق بعد refresh)
                if (! $user->email_verified_at) {
                    $user->email_verified_at = now();
                    $user->save();
                    $user->refresh();
                }

                // تسجيل في الـ log للتأكد من أن التوثيق تم
                \Log::info('Google OAuth user processed', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at?->toDateTimeString(),
                    'has_profile_photo' => ! empty($user->profile_photo_path),
                ]);

                // تسجيل الدخول التلقائي
                Auth::login($user, true);

                // إعادة توليد الـ session لضمان الأمان
                request()->session()->regenerate();

                return redirect()->route('dashboard');
            });
        } catch (\Exception $e) {
            \Log::error('Google OAuth callback error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('login')
                ->with('error', 'فشل تسجيل الدخول عبر Google. يرجى المحاولة مرة أخرى.');
        }
    }

    /**
     * إنشاء مستخدم جديد من بيانات Google
     */
    protected function createUserFromGoogle($googleUser): User
    {
        // توليد رقم هاتف عشوائي فريد
        $phone = $this->phoneNumberService->generateUniquePhoneNumber();

        // إنشاء المستخدم
        $user = User::create([
            'google_id' => $googleUser->getId(),
            'name' => $googleUser->getName(),
            'email' => $googleUser->getEmail(),
            'phone' => $phone,
            'email_verified_at' => now(),
            'password' => bcrypt(Str::random(32)), // كلمة مرور عشوائية (لن تُستخدم)
            'account_type' => 'normal',
        ]);

        // التأكد من حفظ المستخدم
        if (! $user->exists) {
            throw new \Exception('فشل في إنشاء المستخدم');
        }

        // حفظ رابط صورة Google مباشرة في قاعدة البيانات (بدون تحميل)
        if ($googleUser->getAvatar()) {
            $user->update([
                'profile_photo_path' => $googleUser->getAvatar(),
            ]);

            \Log::info('Google avatar URL stored in database', [
                'user_id' => $user->id,
                'avatar_url' => $googleUser->getAvatar(),
            ]);
        }

        // إنشاء حساب مالي للمستخدم
        try {
            $this->accountService->getOrCreateAccount($user);
        } catch (\Exception $e) {
            \Log::warning('Failed to create account for Google user', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            // نستمر حتى لو فشل إنشاء الحساب المالي
        }

        return $user;
    }

    /**
     * تحميل وحفظ صورة الملف الشخصي من Google
     */
    protected function downloadAndStoreProfilePhoto(User $user, string $avatarUrl): void
    {
        try {
            \Log::info('Attempting to download Google profile photo', [
                'user_id' => $user->id,
                'avatar_url' => $avatarUrl,
            ]);

            // استخدام Guzzle HTTP Client مع إعدادات SSL للبيئة المحلية
            $client = new Client([
                'verify' => ! app()->environment('local'),
                'timeout' => 10, // إضافة timeout لتجنب الانتظار الطويل
            ]);

            $response = $client->get($avatarUrl);
            $imageContent = $response->getBody()->getContents();

            if (empty($imageContent)) {
                \Log::warning('Google avatar URL returned empty content', [
                    'user_id' => $user->id,
                    'avatar_url' => $avatarUrl,
                ]);

                return;
            }

            // تحديد امتداد الصورة من URL أو Content-Type
            $extension = 'jpg';
            $contentType = $response->getHeader('Content-Type')[0] ?? '';

            if (str_contains($contentType, 'png')) {
                $extension = 'png';
            } elseif (str_contains($contentType, 'gif')) {
                $extension = 'gif';
            } elseif (str_contains($contentType, 'webp')) {
                $extension = 'webp';
            }

            // حذف الصورة القديمة إن وجدت
            if ($user->profile_photo_path && Storage::disk('public')->exists($user->profile_photo_path)) {
                Storage::disk('public')->delete($user->profile_photo_path);
            }

            // حفظ الصورة في storage/app/public/profile-photos
            $filename = 'profile-photos/'.Str::uuid().'.'.$extension;
            Storage::disk('public')->put($filename, $imageContent);

            // تحديث مسار الصورة في قاعدة البيانات باستخدام المسار النسبي
            $user->update([
                'profile_photo_path' => $filename,
            ]);

            \Log::info('Google profile photo downloaded successfully', [
                'user_id' => $user->id,
                'filename' => $filename,
                'file_size' => strlen($imageContent),
                'content_type' => $contentType,
            ]);
        } catch (\Exception $e) {
            // في حالة فشل تحميل الصورة، نستمر بدونها
            \Log::warning('Failed to download Google profile photo', [
                'user_id' => $user->id,
                'avatar_url' => $avatarUrl,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
