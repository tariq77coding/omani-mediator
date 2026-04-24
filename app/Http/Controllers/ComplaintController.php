<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreComplaintRequest;
use App\Http\Requests\UpdateComplaintRequest;
use App\Models\Complaint;
use App\Models\ComplaintActivity;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class ComplaintController extends Controller
{
    public function index(\Illuminate\Http\Request $request)
    {
        $query = Complaint::with(['user', 'complainedAgainstUser', 'product', 'resolvedBy', 'activities'])
            ->orderBy('created_at', 'desc');

        // فلترة حسب الحالة
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // فلترة حسب الأولوية
        if ($request->has('priority') && $request->priority) {
            $query->where('priority', $request->priority);
        }

        // فلترة حسب المنتج
        if ($request->has('product_id') && $request->product_id) {
            $query->where('product_id', $request->product_id);
        }

        // المستخدم العادي يرى شكاويه فقط
        $isAdmin = auth()->user()->account_type === 'admin' || auth()->user()->account_type === 'assistant';
        if (! $isAdmin) {
            $query->where('user_id', auth()->id());
        }

        $complaints = $query->paginate(15);

        // إحصائيات محسّنة - استعلام واحد بدلاً من 5
        $statsQuery = Complaint::query();
        if (! $isAdmin) {
            $statsQuery->where('user_id', auth()->id());
        }

        $stats = $statsQuery
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as resolved,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected
            ', ['pending', 'in_progress', 'resolved', 'rejected'])
            ->first();

        $stats = [
            'total' => $stats->total ?? 0,
            'pending' => $stats->pending ?? 0,
            'in_progress' => $stats->in_progress ?? 0,
            'resolved' => $stats->resolved ?? 0,
            'rejected' => $stats->rejected ?? 0,
        ];

        $products = Product::active()->orderBy('name')->get();

        return view('admin.complaints', compact('complaints', 'stats', 'products'));
    }

    public function create()
    {
        $products = Product::active()->orderBy('name')->get();
        $users = \App\Models\User::orderBy('name')->get();

        return view('admin.complaints.create', compact('products', 'users'));
    }

    public function store(StoreComplaintRequest $request)
    {
        $validated = $request->validated();

        return DB::transaction(function () use ($validated) {
            $complaint = Complaint::create([
                'user_id' => auth()->id(),
                'complained_against_user_id' => $validated['complained_against_user_id'] ?? null,
                'product_id' => $validated['product_id'] ?? null,
                'subject' => $validated['subject'],
                'description' => $validated['description'],
                'priority' => $validated['priority'],
                'status' => 'pending',
            ]);

            // تسجيل الإجراء
            ComplaintActivity::create([
                'complaint_id' => $complaint->id,
                'user_id' => auth()->id(),
                'action_type' => 'created',
                'description' => 'تم إنشاء الشكوى',
            ]);

            return redirect()->route('complaints.index')->with('success', 'تم إرسال الشكوى بنجاح');
        });
    }

    public function show(Complaint $complaint)
    {
        // التحقق من الصلاحيات
        if ($complaint->user_id !== auth()->id() &&
            auth()->user()->account_type !== 'admin' &&
            auth()->user()->account_type !== 'assistant') {
            abort(403, 'غير مصرح لك بعرض هذه الشكوى');
        }

        $complaint->load(['user', 'complainedAgainstUser', 'product', 'resolvedBy', 'activities.user']);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json($complaint);
        }

        return view('admin.complaints.show', compact('complaint'));
    }

    public function update(UpdateComplaintRequest $request, Complaint $complaint)
    {
        // التحقق من الصلاحيات - فقط الإدارة يمكنها التعديل
        if (auth()->user()->account_type !== 'admin' && auth()->user()->account_type !== 'assistant') {
            abort(403, 'غير مصرح لك بتعديل هذه الشكوى');
        }

        $validated = $request->validated();

        return DB::transaction(function () use ($complaint, $validated) {
            $oldStatus = $complaint->status;
            $oldPriority = $complaint->priority;

            // تحديث الحالة
            $updateData = [
                'status' => $validated['status'],
            ];

            if (isset($validated['priority'])) {
                $updateData['priority'] = $validated['priority'];
            }

            if ($validated['status'] === 'resolved' || $validated['status'] === 'rejected') {
                $updateData['resolved_by'] = auth()->id();
                $updateData['resolved_at'] = now();
                if (isset($validated['resolution_notes'])) {
                    $updateData['resolution_notes'] = $validated['resolution_notes'];
                }

                // إضافة 5 نقاط للمساعد عند حل المشكلة
                if ($validated['status'] === 'resolved' && auth()->user()->account_type === 'assistant') {
                    $assistant = auth()->user();
                    $assistant->increment('promotion_score', 5);
                }
            }

            if (isset($validated['admin_notes'])) {
                $updateData['admin_notes'] = $validated['admin_notes'];
            }

            $complaint->update($updateData);

            // تسجيل الإجراءات
            if ($oldStatus !== $validated['status']) {
                ComplaintActivity::create([
                    'complaint_id' => $complaint->id,
                    'user_id' => auth()->id(),
                    'action_type' => 'status_changed',
                    'field_name' => 'status',
                    'old_value' => $oldStatus,
                    'new_value' => $validated['status'],
                    'description' => 'تم تغيير حالة الشكوى من '.$this->getStatusLabel($oldStatus).' إلى '.$this->getStatusLabel($validated['status']),
                ]);
            }

            if (isset($validated['priority']) && $oldPriority !== $validated['priority']) {
                ComplaintActivity::create([
                    'complaint_id' => $complaint->id,
                    'user_id' => auth()->id(),
                    'action_type' => 'priority_changed',
                    'field_name' => 'priority',
                    'old_value' => $oldPriority,
                    'new_value' => $validated['priority'],
                    'description' => 'تم تغيير أولوية الشكوى',
                ]);
            }

            if (isset($validated['admin_notes'])) {
                ComplaintActivity::create([
                    'complaint_id' => $complaint->id,
                    'user_id' => auth()->id(),
                    'action_type' => 'notes_updated',
                    'description' => 'تم تحديث ملاحظات الإدارة',
                ]);
            }

            return redirect()->route('complaints.show', $complaint)->with('success', 'تم تحديث الشكوى بنجاح');
        });
    }

    public function destroy(Complaint $complaint)
    {
        // التحقق من الصلاحيات - فقط الإدارة يمكنها الحذف
        if (auth()->user()->account_type !== 'admin' && auth()->user()->account_type !== 'assistant') {
            abort(403, 'غير مصرح لك بحذف هذه الشكوى');
        }

        $complaint->delete();

        return redirect()->route('complaints.index')->with('success', 'تم حذف الشكوى بنجاح');
    }

    private function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'قيد الانتظار',
            'in_progress' => 'قيد المعالجة',
            'resolved' => 'تم الحل',
            'rejected' => 'مرفوضة',
            default => $status,
        };
    }
}
