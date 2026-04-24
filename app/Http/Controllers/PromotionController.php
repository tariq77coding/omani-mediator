<?php

namespace App\Http\Controllers;

use App\Models\AdminPromotionRequest;
use App\Models\User;
use App\Services\PromotionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PromotionController extends Controller
{
    public function __construct(
        protected PromotionService $promotionService
    ) {}

    public function index()
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $users = User::with(['promotedByUser'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        // جلب طلبات ترقية المديرين المعلقة
        $pendingAdminRequests = AdminPromotionRequest::with(['requestedBy', 'targetUser'])
            ->pending()
            ->orderBy('created_at', 'desc')
            ->get();

        // جلب عدد المديرين الحاليين
        $adminsCount = $this->promotionService->getAdminsCount();
        $canAddAdmin = $this->promotionService->canAddAdmin();
        $currentAdmins = $this->promotionService->getCurrentAdmins();
        $hasExcessAdmins = $this->promotionService->hasExcessAdmins();
        $excessAdmins = $this->promotionService->getExcessAdmins();
        $latestPromotedAdmin = $this->promotionService->getLatestPromotedAdmin();

        return view('admin.promotions', compact('users', 'pendingAdminRequests', 'adminsCount', 'canAddAdmin', 'currentAdmins', 'hasExcessAdmins', 'excessAdmins', 'latestPromotedAdmin'));
    }

    public function promote(Request $request, User $user)
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'غير مصرح لك بترقية المستخدمين. فقط المدير يمكنه ترقية المستخدمين');
        }

        $accountTypes = ['normal', 'assistant', 'admin'];
        if (Auth::user()->isSiteAdmin()) {
            $accountTypes[] = 'site_admin';
        }

        $validated = $request->validate([
            'new_type' => ['required', 'in:'.implode(',', $accountTypes)],
            'promotion_notes' => ['nullable', 'string', 'max:1000'],
            'promotion_score' => ['nullable', 'integer', 'min:0'],
        ], [
            'new_type.required' => 'نوع الحساب الجديد مطلوب',
            'new_type.in' => 'نوع الحساب يجب أن يكون normal أو assistant أو admin',
            'promotion_notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
            'promotion_score.integer' => 'النقاط يجب أن تكون رقماً',
            'promotion_score.min' => 'النقاط يجب أن تكون أكبر من أو تساوي الصفر',
        ]);

        // التحقق من أن الترقية منطقية
        if ($user->isSiteAdmin() && ! Auth::user()->isSiteAdmin()) {
            return redirect()->back()->with('error', 'لا يمكن تغيير نوع حساب مدير الموقع إلا من قبل مدير موقع آخر');
        }

        if ($user->isAdmin() && $validated['new_type'] !== 'admin' && ! Auth::user()->isSiteAdmin()) {
            return redirect()->back()->with('error', 'لا يمكن تغيير نوع حساب المدير');
        }

        // إذا كانت الترقية إلى admin، استخدم نظام طلبات الترقية
        if ($validated['new_type'] === 'admin' && Auth::user()->isAdmin()) {
            try {
                $this->promotionService->createAdminPromotionRequest(
                    Auth::user(),
                    $user,
                    $validated['promotion_notes'] ?? null
                );

                return redirect()->back()->with('success', 'تم إنشاء طلب ترقية مدير. سيتم مراجعته من قبل المدير الآخر إن وجد.');
            } catch (\Exception $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }
        }

        // للترقية إلى assistant أو من قبل site_admin
        try {
            $this->promotionService->manualPromote(
                $user,
                $validated['new_type'],
                $validated['promotion_notes'] ?? null,
                Auth::id()
            );

            $oldType = $user->account_type;

            return redirect()->back()->with('success', "تم ترقية المستخدم {$user->name} من {$oldType} إلى {$validated['new_type']} بنجاح");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * إنشاء طلب ترقية مدير جديد
     */
    public function createAdminRequest(Request $request)
    {
        if (! Auth::user()->isAdmin()) {
            abort(403, 'فقط المديرون يمكنهم طلب ترقية مدير جديد');
        }

        $validated = $request->validate([
            'target_user_id' => ['required', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'target_user_id.required' => 'المستخدم المستهدف مطلوب',
            'target_user_id.exists' => 'المستخدم المحدد غير موجود',
            'reason.max' => 'السبب يجب ألا يتجاوز 1000 حرف',
        ]);

        $targetUser = User::findOrFail($validated['target_user_id']);

        try {
            $this->promotionService->createAdminPromotionRequest(
                Auth::user(),
                $targetUser,
                $validated['reason'] ?? null
            );

            return redirect()->back()->with('success', 'تم إنشاء طلب ترقية مدير بنجاح');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * الموافقة على طلب ترقية مدير
     */
    public function approveAdminRequest(AdminPromotionRequest $request)
    {
        if (! Auth::user()->isAdmin()) {
            abort(403, 'فقط المديرون يمكنهم الموافقة على طلبات الترقية');
        }

        try {
            $this->promotionService->approveAdminPromotionRequest($request, Auth::user());

            return redirect()->back()->with('success', 'تمت الموافقة على طلب الترقية بنجاح');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * رفض طلب ترقية مدير
     */
    public function rejectAdminRequest(Request $request, AdminPromotionRequest $adminRequest)
    {
        if (! Auth::user()->isAdmin()) {
            abort(403, 'فقط المديرون يمكنهم رفض طلبات الترقية');
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'rejection_reason.max' => 'سبب الرفض يجب ألا يتجاوز 1000 حرف',
        ]);

        try {
            $this->promotionService->rejectAdminPromotionRequest(
                $adminRequest,
                Auth::user(),
                $validated['rejection_reason'] ?? null
            );

            return redirect()->back()->with('success', 'تم رفض طلب الترقية');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * تقليل رتبة المساعد
     */
    public function demoteAssistant(Request $request, User $assistant)
    {
        if (! Auth::user()->isAdmin()) {
            abort(403, 'فقط المديرون يمكنهم تقليل رتبة المساعدين');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'reason.max' => 'السبب يجب ألا يتجاوز 1000 حرف',
        ]);

        try {
            $this->promotionService->demoteAssistant(
                $assistant,
                Auth::user(),
                $validated['reason'] ?? null
            );

            return redirect()->back()->with('success', "تم تقليل رتبة المساعد {$assistant->name} إلى مستخدم عادي");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * تقليل رتبة مدير زائد تلقائياً
     */
    public function autoDemoteExcessAdmin()
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'فقط المديرون يمكنهم تقليل رتبة المديرين الزائدين');
        }

        try {
            $demotedAdmin = $this->promotionService->autoDemoteExcessAdmin(Auth::user());

            if ($demotedAdmin) {
                return redirect()->back()->with('success', "تم تقليل رتبة المدير الزائد {$demotedAdmin->name} (ID: {$demotedAdmin->id}) تلقائياً إلى مساعد");
            }

            return redirect()->back()->with('info', 'لا يوجد مديرين زائدين');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * تقليل رتبة مدير محدد
     */
    public function demoteAdmin(Request $request, User $admin)
    {
        if (! Auth::user()->isAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'فقط المديرون يمكنهم تقليل رتبة المديرين');
        }

        if (! $admin->isAdmin()) {
            return redirect()->back()->with('error', 'المستخدم المحدد ليس مديراً');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'reason.max' => 'السبب يجب ألا يتجاوز 1000 حرف',
        ]);

        try {
            $this->promotionService->demoteAdmin(
                $admin,
                Auth::user(),
                $validated['reason'] ?? null
            );

            return redirect()->back()->with('success', "تم تقليل رتبة المدير {$admin->name} (ID: {$admin->id}) إلى مساعد");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
