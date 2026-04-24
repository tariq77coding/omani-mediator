<?php

namespace App\Http\Controllers;

use App\Models\PhoneVerificationRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PhoneVerificationRequestController extends Controller
{
    /**
     * عرض صفحة طلب إضافة رقم جوال
     */
    public function create()
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال بالفعل
        if ($user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('info', 'لديك رقم جوال مسجل بالفعل.');
        }

        // التحقق من وجود طلب قيد الانتظار
        $pendingRequest = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('phone_verification_requests')) {
                $pendingRequest = $user->phoneVerificationRequests()->pending()->first();
            }
        } catch (\Exception $e) {
            // الجدول غير موجود بعد، تجاهل الخطأ
            $pendingRequest = null;
        }

        return view('phone-verification.request', [
            'pendingRequest' => $pendingRequest,
        ]);
    }

    /**
     * حفظ طلب إضافة رقم جوال
     */
    public function store(Request $request)
    {
        $user = auth()->user();

        // التحقق من وجود رقم جوال بالفعل
        if ($user->hasPhone()) {
            return redirect()->route('settings.index')
                ->with('info', 'لديك رقم جوال مسجل بالفعل.');
        }

        // التحقق من وجود طلب قيد الانتظار
        $pendingRequest = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('phone_verification_requests')) {
                $pendingRequest = $user->phoneVerificationRequests()->pending()->first();
            }
        } catch (\Exception $e) {
            // الجدول غير موجود بعد، تجاهل الخطأ
            $pendingRequest = null;
        }

        if ($pendingRequest) {
            return redirect()->back()
                ->with('error', 'لديك طلب قيد الانتظار بالفعل. يرجى انتظار مراجعة الإدارة.');
        }

        $validated = $request->validate([
            'phone' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (! preg_match('/^[0-9]{8}$/', $value)) {
                        $fail('رقم الجوال يجب أن يكون 8 أرقام');

                        return;
                    }
                    $phoneFullValue = '+968'.$value;
                    if (User::where('phone', $phoneFullValue)->exists()) {
                        $fail('رقم الجوال مستخدم مسبقاً في حساب آخر');
                    }
                },
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'phone.required' => 'رقم الجوال مطلوب',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        PhoneVerificationRequest::create([
            'user_id' => $user->id,
            'phone' => $validated['phone'],
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('settings.index')
            ->with('success', 'تم إرسال طلب إضافة رقم الجوال بنجاح. سيتم مراجعته من قبل الإدارة قريباً.');
    }

    /**
     * عرض قائمة طلبات إضافة رقم الجوال (للمديرين)
     */
    public function index()
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $requests = PhoneVerificationRequest::with(['user', 'reviewedByUser'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('admin.phone-verification-requests.index', compact('requests'));
    }

    /**
     * الموافقة على طلب إضافة رقم جوال
     */
    public function approve(PhoneVerificationRequest $phoneVerificationRequest)
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'غير مصرح لك بالموافقة على الطلبات');
        }

        if ($phoneVerificationRequest->status !== 'pending') {
            return redirect()->back()->with('error', 'هذا الطلب تمت معالجته بالفعل.');
        }

        // التحقق من أن الرقم غير مستخدم
        $phoneFullValue = '+968'.$phoneVerificationRequest->phone;
        $existingUser = User::where('phone', $phoneFullValue)->first();
        if ($existingUser && $existingUser->id !== $phoneVerificationRequest->user_id) {
            return redirect()->back()->with('error', 'رقم الجوال مستخدم بالفعل في حساب آخر.');
        }

        DB::transaction(function () use ($phoneVerificationRequest) {
            // تحديث رقم الجوال للمستخدم
            $phoneVerificationRequest->user->update([
                'phone' => $phoneFullValue,
            ]);

            // تحديث حالة الطلب
            $phoneVerificationRequest->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
        });

        return redirect()->back()->with('success', 'تم الموافقة على الطلب وإضافة رقم الجوال للمستخدم بنجاح.');
    }

    /**
     * رفض طلب إضافة رقم جوال
     */
    public function reject(Request $request, PhoneVerificationRequest $phoneVerificationRequest)
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'غير مصرح لك برفض الطلبات');
        }

        if ($phoneVerificationRequest->status !== 'pending') {
            return redirect()->back()->with('error', 'هذا الطلب تمت معالجته بالفعل.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'سبب الرفض مطلوب',
            'rejection_reason.max' => 'سبب الرفض يجب ألا يتجاوز 1000 حرف',
        ]);

        $phoneVerificationRequest->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        return redirect()->back()->with('success', 'تم رفض الطلب بنجاح.');
    }
}
