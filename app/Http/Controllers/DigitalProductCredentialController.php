<?php

namespace App\Http\Controllers;

use App\Models\DigitalProductCredential;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DigitalProductCredentialController extends Controller
{
    /**
     * إنشاء أو تحديث بيانات منتج رقمي
     */
    public function store(Request $request, Product $product)
    {
        // التحقق من أن المنتج رقمي
        if (! $product->isDigital()) {
            return response()->json([
                'success' => false,
                'message' => 'هذا المنتج ليس منتجاً رقمياً',
            ], 400);
        }

        // التحقق من الصلاحيات - فقط صاحب المنتج
        if ($product->user_id !== auth()->id()) {
            abort(403, 'غير مصرح لك بإضافة بيانات لهذا المنتج');
        }

        // التحقق من أن المنتج لم يُبع بعد
        if ($product->status === 'sold') {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن تعديل بيانات منتج تم بيعه',
            ], 400);
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
        ], [
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'يجب إدخال بريد إلكتروني صحيح',
            'password.required' => 'كلمة المرور مطلوبة',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل',
        ]);

        return DB::transaction(function () use ($product, $validated) {
            // البحث عن بيانات موجودة
            $credentials = $product->digitalCredentials;

            if ($credentials) {
                // تحديث البيانات الموجودة (مع علامة التعديل)
                if (! $credentials->canBeEdited()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'لا يمكن تعديل بيانات منتج تم بيعه',
                    ], 400);
                }

                $credentials->update([
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                ]);

                // تسجيل التعديل
                $credentials->markAsEdited();
            } else {
                // إنشاء بيانات جديدة
                $credentials = DigitalProductCredential::create([
                    'user_id' => auth()->id(),
                    'product_id' => $product->id,
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => $credentials->wasRecentlyCreated ? 'تم إضافة البيانات بنجاح' : 'تم تحديث البيانات بنجاح',
                'data' => [
                    'has_recent_edit' => $credentials->hasRecentEdit(),
                ],
            ]);
        });
    }

    /**
     * عرض بيانات منتج رقمي
     * فقط للبائع (قبل البيع) أو المشتري (بعد البيع)
     */
    public function show(Product $product)
    {
        // التحقق من أن المنتج رقمي
        if (! $product->isDigital()) {
            abort(404, 'المنتج غير موجود أو ليس منتجاً رقمياً');
        }

        $credentials = $product->getDigitalCredentialsForUser(auth()->id());

        if (! $credentials) {
            abort(403, 'غير مصرح لك بعرض بيانات هذا المنتج');
        }

        return response()->json([
            'success' => true,
            'data' => [
                'email' => $credentials->email, // يتم فك التشفير تلقائياً
                'password' => $credentials->password, // يتم فك التشفير تلقائياً
                'has_recent_edit' => $credentials->hasRecentEdit(),
                'is_sold' => $credentials->is_sold,
                'sold_at' => $credentials->sold_at,
            ],
        ]);
    }

    /**
     * تحديث بيانات منتج رقمي
     * لا يمكن التعديل بعد البيع
     */
    public function update(Request $request, Product $product)
    {
        // التحقق من أن المنتج رقمي
        if (! $product->isDigital()) {
            return response()->json([
                'success' => false,
                'message' => 'هذا المنتج ليس منتجاً رقمياً',
            ], 400);
        }

        // التحقق من الصلاحيات
        if ($product->user_id !== auth()->id()) {
            abort(403, 'غير مصرح لك بتعديل بيانات هذا المنتج');
        }

        $credentials = $product->digitalCredentials;

        if (! $credentials) {
            return response()->json([
                'success' => false,
                'message' => 'لا توجد بيانات لهذا المنتج',
            ], 404);
        }

        // التحقق من إمكانية التعديل
        if (! $credentials->canBeEdited()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن تعديل بيانات منتج تم بيعه',
            ], 400);
        }

        $validated = $request->validate([
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'password' => ['sometimes', 'required', 'string', 'min:6', 'max:255'],
        ], [
            'email.email' => 'يجب إدخال بريد إلكتروني صحيح',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل',
        ]);

        // تحديث الحقول المطلوبة فقط
        if ($request->has('email')) {
            $credentials->email = $validated['email'];
        }

        if ($request->has('password')) {
            $credentials->password = $validated['password'];
        }

        // حفظ التغييرات وتسجيل التعديل
        $credentials->save();
        $credentials->markAsEdited();

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث البيانات بنجاح',
            'data' => [
                'has_recent_edit' => $credentials->hasRecentEdit(),
            ],
        ]);
    }

    /**
     * نقل ملكية المنتج للمشتري بعد البيع
     */
    public function transfer(Request $request, Product $product)
    {
        // التحقق من أن المنتج رقمي
        if (! $product->isDigital()) {
            return response()->json([
                'success' => false,
                'message' => 'هذا المنتج ليس منتجاً رقمياً',
            ], 400);
        }

        // فقط صاحب المنتج يمكنه نقل الملكية
        if ($product->user_id !== auth()->id() && ! auth()->user()->isAdmin()) {
            abort(403, 'غير مصرح لك بنقل ملكية هذا المنتج');
        }

        $validated = $request->validate([
            'buyer_id' => ['required', 'exists:users,id'],
        ], [
            'buyer_id.required' => 'معرّف المشتري مطلوب',
            'buyer_id.exists' => 'المشتري غير موجود',
        ]);

        $credentials = $product->digitalCredentials;

        if (! $credentials) {
            return response()->json([
                'success' => false,
                'message' => 'لا توجد بيانات لهذا المنتج',
            ], 404);
        }

        if ($credentials->is_sold) {
            return response()->json([
                'success' => false,
                'message' => 'المنتج تم بيعه مسبقاً',
            ], 400);
        }

        return DB::transaction(function () use ($credentials, $validated, $product) {
            // نقل الملكية
            $credentials->transferToBuyer($validated['buyer_id']);

            // تحديث حالة المنتج
            $product->update([
                'status' => 'sold',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم نقل ملكية المنتج للمشتري بنجاح',
            ]);
        });
    }

    /**
     * التحقق من وجود علامة التعديل
     */
    public function checkEditStatus(Product $product)
    {
        $credentials = $product->digitalCredentials;

        if (! $credentials) {
            return response()->json([
                'success' => true,
                'has_recent_edit' => false,
            ]);
        }

        return response()->json([
            'success' => true,
            'has_recent_edit' => $credentials->hasRecentEdit(),
            'edited_at' => $credentials->edited_at,
        ]);
    }
}
