<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendPhoneVerificationRequest;
use App\Http\Requests\VerifyPhoneCodeRequest;
use App\Services\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class VerificationController extends Controller
{
    public function __construct(
        protected VerificationService $verificationService
    ) {}

    /**
     * إرسال رمز تحقق عبر واتساب
     */
    public function sendPhoneCode(SendPhoneVerificationRequest $request)
    {
        $user = Auth::user();
        $phone = $request->validated()['phone'] ?? $user->phone;

        if (! $phone) {
            return response()->json([
                'success' => false,
                'message' => 'رقم الهاتف مطلوب',
            ], 400);
        }

        try {
            // Rate limiting
            $executed = RateLimiter::attempt(
                'whatsapp-verification:'.$user->id,
                $perMinute = 3,
                function () use ($user, $phone) {
                    $this->verificationService->sendPhoneVerificationCode($user, $phone);
                }
            );

            if (! $executed) {
                return response()->json([
                    'success' => false,
                    'message' => 'تم تجاوز الحد المسموح (3 محاولات في الدقيقة). يرجى المحاولة بعد دقيقة واحدة',
                ], 429);
            }

            return response()->json([
                'success' => true,
                'message' => 'تم إرسال رمز التحقق عبر واتساب إلى رقم هاتفك',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * التحقق من رمز التحقق عبر واتساب
     */
    public function verifyPhoneCode(VerifyPhoneCodeRequest $request)
    {
        $user = Auth::user();
        $code = $request->validated()['code'];

        // Rate limiting
        $executed = RateLimiter::attempt(
            'verify-code:'.$user->id,
            $perMinute = 10,
            function () use ($user, $code) {
                return $this->verificationService->verifyPhoneCode($user, $code);
            }
        );

        if ($executed === false) {
            return response()->json([
                'success' => false,
                'message' => 'تم تجاوز الحد المسموح (10 محاولات في الدقيقة). يرجى المحاولة بعد دقيقة واحدة',
            ], 429);
        }

        if ($executed === true) {
            return response()->json([
                'success' => true,
                'message' => 'تم توثيق رقم الهاتف بنجاح',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية',
        ], 400);
    }

    /**
     * إرسال رابط توثيق البريد الإلكتروني
     */
    public function sendEmailLink(Request $request)
    {
        $user = Auth::user();

        try {
            $this->verificationService->sendEmailVerificationLink($user);

            return response()->json([
                'success' => true,
                'message' => 'تم إرسال رابط التوثيق إلى بريدك الإلكتروني',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * التحقق من رابط البريد الإلكتروني
     */
    public function verifyEmailToken(Request $request, string $token)
    {
        try {
            $verified = $this->verificationService->verifyEmailToken($token);

            if ($verified) {
                return redirect()->route('dashboard')->with('success', 'تم توثيق البريد الإلكتروني بنجاح');
            }

            return redirect()->route('dashboard')->with('error', 'رابط التوثيق غير صحيح أو منتهي الصلاحية');
        } catch (\Exception $e) {
            return redirect()->route('dashboard')->with('error', 'حدث خطأ: '.$e->getMessage());
        }
    }

    /**
     * توثيق عبر الدفع الإلكتروني
     */
    public function verifyByPayment(Request $request)
    {
        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:1', 'max:10'],
        ], [
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'amount.min' => 'المبلغ يجب أن يكون 1 ريال على الأقل',
            'amount.max' => 'المبلغ يجب ألا يتجاوز 10 ريال',
        ]);

        try {
            $amount = $validated['amount'] ?? 1.0;
            $this->verificationService->verifyByPayment(Auth::user(), $amount);

            return response()->json([
                'success' => true,
                'message' => 'تم توثيق الحساب عبر الدفع الإلكتروني بنجاح',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }
}
