<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinancialController extends Controller
{
    public function __construct(
        protected AccountService $accountService
    ) {}

    /**
     * عرض لوحة التحكم المالية
     */
    public function index(Request $request)
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        // تاريخ الفترة (افتراضي: اليوم)
        $dateFilter = $request->input('date', 'today');
        $startDate = Carbon::parse($dateFilter === 'today' ? today() : $dateFilter)->startOfDay();
        $endDate = $startDate->copy()->endOfDay();

        // إحصائيات اليوم
        $todayDeposits = $this->accountService->getTodayDeposits();
        $todayFees = $this->accountService->getTodayFees();
        $todayTransactions = Transaction::whereDate('created_at', today())->count();

        // إحصائيات الفترة المحددة
        $periodDeposits = Transaction::deposits()
            ->completed()
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('amount');

        $periodFees = $this->accountService->getFeesByDateRange($startDate, $endDate);

        // قائمة العمليات اليومية
        $transactions = Transaction::with(['user', 'processedByUser'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->latest()
            ->paginate(50);

        // إجمالي المكاسب الكلية
        $totalFees = Transaction::fees()->completed()->sum('amount');

        return view('admin.financial', compact(
            'todayDeposits',
            'todayFees',
            'todayTransactions',
            'periodDeposits',
            'periodFees',
            'totalFees',
            'transactions',
            'dateFilter'
        ));
    }

    /**
     * شحن حساب مستخدم
     */
    public function deposit(Request $request, User $user)
    {
        if (! auth()->user()->isAdmin()) {
            abort(403, 'فقط المدير يمكنه شحن الحسابات');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.001'],
            'payment_method' => ['nullable', 'string', 'in:bank_transfer,card,wallet,manual'],
            'reference_number' => ['nullable', 'string', 'max:255', 'unique:transactions,reference_number'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'amount.required' => 'المبلغ مطلوب',
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'amount.min' => 'المبلغ يجب أن يكون أكبر من الصفر',
            'payment_method.in' => 'طريقة الدفع غير صحيحة',
            'reference_number.unique' => 'رقم المرجع مستخدم مسبقاً',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        try {
            $transaction = $this->accountService->deposit(
                user: $user,
                amount: $validated['amount'],
                paymentMethod: $validated['payment_method'] ?? 'manual',
                referenceNumber: $validated['reference_number'] ?? null,
                notes: $validated['notes'] ?? null
            );

            return redirect()->back()->with('success', "تم شحن حساب {$user->name} بنجاح. المبلغ: {$validated['amount']} ريال");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'حدث خطأ أثناء شحن الحساب: '.$e->getMessage());
        }
    }

    /**
     * تعديل رصيد مستخدم يدوياً
     */
    public function adjust(Request $request, User $user)
    {
        if (! auth()->user()->isAdmin()) {
            abort(403, 'فقط المدير يمكنه تعديل الأرصدة');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'amount.required' => 'المبلغ مطلوب',
            'amount.numeric' => 'المبلغ يجب أن يكون رقماً',
            'reason.required' => 'السبب مطلوب',
            'reason.max' => 'السبب يجب ألا يتجاوز 500 حرف',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        try {
            $transaction = $this->accountService->adjust(
                user: $user,
                amount: $validated['amount'],
                reason: $validated['reason'],
                notes: $validated['notes'] ?? null
            );

            $message = $validated['amount'] > 0
                ? "تم إضافة {$validated['amount']} ريال لحساب {$user->name}"
                : 'تم خصم '.abs($validated['amount'])." ريال من حساب {$user->name}";

            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'حدث خطأ أثناء تعديل الرصيد: '.$e->getMessage());
        }
    }

    /**
     * عرض تفاصيل حساب مستخدم
     */
    public function showUserAccount(User $user)
    {
        if (! auth()->user()->isAdmin() && ! auth()->user()->isAssistant()) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $account = $user->account ?? $this->accountService->getOrCreateAccount($user);
        $transactions = $user->transactions()->with('processedByUser')->latest()->paginate(50);

        return view('admin.user-account', compact('user', 'account', 'transactions'));
    }
}
