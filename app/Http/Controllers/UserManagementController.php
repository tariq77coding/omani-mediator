<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    public function __construct(
        protected ProfilePhotoService $photoService
    ) {}

    /**
     * عرض قائمة المستخدمين
     */
    public function index(Request $request)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_users')) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $query = User::query();

        // البحث
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // التصفية حسب نوع الحساب
        if ($request->has('account_type') && $request->account_type) {
            $query->where('account_type', $request->account_type);
        }

        $users = $query->with(['promotedByUser'])
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        $accountTypes = ['normal', 'assistant', 'admin', 'site_admin'];

        return view('admin.users.index', compact('users', 'accountTypes'));
    }

    /**
     * عرض تفاصيل مستخدم معين
     */
    public function show(User $user)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_users')) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $user->load([
            'grantedPermissions.permission',
            'revokedPermissions.permission',
            'permissionLogs.performedByUser',
            'permissionLogs.permission',
        ]);

        $allPermissions = Permission::active()->orderBy('category')->orderBy('display_name')->get();
        $userPermissions = $user->getAllPermissions();
        $recentLogs = $user->permissionLogs()->with(['performedByUser', 'permission'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return view('admin.users.show', compact('user', 'allPermissions', 'userPermissions', 'recentLogs'));
    }

    /**
     * إنشاء مستخدم جديد من واجهة الإدارة
     */
    public function create()
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_users')) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $accountTypes = ['normal', 'assistant', 'admin'];
        if (Auth::user()->isSiteAdmin()) {
            $accountTypes[] = 'site_admin';
        }

        return view('admin.users.create', compact('accountTypes'));
    }

    /**
     * حفظ مستخدم جديد
     */
    public function store(Request $request)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_users')) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        $accountTypes = ['normal', 'assistant', 'admin'];
        if (Auth::user()->isSiteAdmin()) {
            $accountTypes[] = 'site_admin';
        }

        // التحقق من صورة الملف الشخصي فقط إذا كانت موجودة
        $rules = [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if (empty($value) || ! is_string($value)) {
                        return;
                    }
                    // التحقق من أن الرقم 8 أرقام
                    if (! preg_match('/^[0-9]{8}$/', $value)) {
                        $fail('رقم الجوال يجب أن يكون 8 أرقام');

                        return;
                    }
                    $phoneFullValue = '+968'.$value;
                    if (User::where('phone', $phoneFullValue)->exists()) {
                        $fail('رقم الجوال مستخدم مسبقاً');
                    }
                },
            ],
            'account_type' => ['required', 'in:'.implode(',', $accountTypes)],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        // التحقق من صورة الملف الشخصي فقط إذا كانت موجودة
        if ($request->hasFile('profile_photo')) {
            $rules['profile_photo'] = ['image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];
        } else {
            $rules['profile_photo'] = ['nullable'];
        }

        $validated = $request->validate($rules, [
            'name.min' => 'الاسم يجب أن يكون 3 أحرف على الأقل',
            'account_type.in' => 'نوع الحساب غير صحيح',
            'profile_photo.image' => 'يجب أن يكون الملف صورة',
            'profile_photo.mimes' => 'نوع الملف يجب أن يكون: jpg, jpeg, png, gif, أو webp فقط',
            'profile_photo.max' => 'حجم الصورة يجب أن يكون أقل من 5MB',
        ]);

        // معالجة صورة الملف الشخصي
        $profilePhotoPath = null;
        $photo = $request->file('profile_photo');
        if ($photo && $photo instanceof UploadedFile) {
            try {
                $profilePhotoPath = $this->photoService->uploadAndProcess($photo);
            } catch (\Exception $e) {
                \Log::warning('Failed to upload profile photo during user creation', [
                    'error' => $e->getMessage(),
                ]);
                // نستمر بدون الصورة
            }
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => isset($validated['phone']) && ! empty($validated['phone']) ? '+968'.$validated['phone'] : null,
            'account_type' => $validated['account_type'],
            'profile_photo_path' => $profilePhotoPath,
            'password' => bcrypt($validated['password']),
        ]);

        // تسجيل إنشاء الحساب
        $user->logAccountTypeChange('new', $validated['account_type'], Auth::id(), 'تم إنشاء الحساب من واجهة الإدارة');

        return redirect()->route('admin.users.show', $user)
            ->with('success', "تم إنشاء حساب المستخدم {$user->name} بنجاح");
    }

    /**
     * تحديث نوع حساب المستخدم
     */
    public function updateAccountType(Request $request, User $user)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_users')) {
            abort(403, 'غير مصرح لك بتعديل المستخدمين');
        }

        // منع تغيير نوع حساب مدير الموقع
        if ($user->isSiteAdmin() && ! Auth::user()->isSiteAdmin()) {
            abort(403, 'لا يمكن تغيير نوع حساب مدير الموقع');
        }

        $accountTypes = ['normal', 'assistant', 'admin'];
        if (Auth::user()->isSiteAdmin()) {
            $accountTypes[] = 'site_admin';
        }

        $validated = $request->validate([
            'account_type' => ['required', 'in:'.implode(',', $accountTypes)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'account_type.required' => 'نوع الحساب مطلوب',
            'account_type.in' => 'نوع الحساب غير صحيح',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        $oldType = $user->account_type;

        DB::transaction(function () use ($user, $validated, $oldType) {
            $user->update([
                'account_type' => $validated['account_type'],
                'promoted_at' => now(),
                'promoted_by' => Auth::id(),
                'promotion_notes' => $validated['notes'] ?? null,
            ]);

            // تسجيل التغيير
            $user->logAccountTypeChange($oldType, $validated['account_type'], Auth::id(), $validated['notes'] ?? null);
        });

        return redirect()->back()->with('success', "تم تحديث نوع حساب المستخدم من {$oldType} إلى {$validated['account_type']} بنجاح");
    }

    /**
     * منح صلاحية للمستخدم
     */
    public function grantPermission(Request $request, User $user)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_permissions')) {
            abort(403, 'غير مصرح لك بإدارة الصلاحيات');
        }

        $validated = $request->validate([
            'permission_id' => ['required', 'exists:permissions,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'permission_id.required' => 'الصلاحية مطلوبة',
            'permission_id.exists' => 'الصلاحية غير موجودة',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        $permission = Permission::findOrFail($validated['permission_id']);

        if (! $permission->is_active) {
            return redirect()->back()->with('error', 'هذه الصلاحية غير نشطة');
        }

        $user->grantPermission($validated['permission_id'], Auth::id(), $validated['notes'] ?? null);

        return redirect()->back()->with('success', "تم منح صلاحية {$permission->display_name} للمستخدم بنجاح");
    }

    /**
     * سحب صلاحية من المستخدم
     */
    public function revokePermission(Request $request, User $user)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_permissions')) {
            abort(403, 'غير مصرح لك بإدارة الصلاحيات');
        }

        $validated = $request->validate([
            'permission_id' => ['required', 'exists:permissions,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'permission_id.required' => 'الصلاحية مطلوبة',
            'permission_id.exists' => 'الصلاحية غير موجودة',
            'notes.max' => 'الملاحظات يجب ألا تتجاوز 1000 حرف',
        ]);

        $permission = Permission::findOrFail($validated['permission_id']);

        $user->revokePermission($validated['permission_id'], Auth::id(), $validated['notes'] ?? null);

        return redirect()->back()->with('success', "تم سحب صلاحية {$permission->display_name} من المستخدم بنجاح");
    }

    /**
     * إدارة صلاحيات الأدوار (Role Permissions)
     */
    public function rolePermissions()
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_permissions')) {
            abort(403, 'غير مصرح لك بإدارة الصلاحيات');
        }

        $permissions = Permission::active()->orderBy('category')->orderBy('display_name')->get();
        $accountTypes = ['normal', 'assistant', 'admin', 'site_admin'];

        $rolePermissions = [];
        foreach ($accountTypes as $type) {
            $rolePermissions[$type] = RolePermission::where('account_type', $type)
                ->pluck('permission_id')
                ->toArray();
        }

        return view('admin.users.role-permissions', compact('permissions', 'accountTypes', 'rolePermissions'));
    }

    /**
     * تحديث صلاحيات الدور
     */
    public function updateRolePermissions(Request $request)
    {
        if (! Auth::user()->isSiteAdmin() && ! Auth::user()->hasPermission('manage_permissions')) {
            abort(403, 'غير مصرح لك بإدارة الصلاحيات');
        }

        $validated = $request->validate([
            'account_type' => ['required', 'in:normal,assistant,admin,site_admin'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,id'],
        ], [
            'account_type.required' => 'نوع الحساب مطلوب',
            'account_type.in' => 'نوع الحساب غير صحيح',
            'permissions.array' => 'الصلاحيات يجب أن تكون مصفوفة',
            'permissions.*.exists' => 'إحدى الصلاحيات غير موجودة',
        ]);

        DB::transaction(function () use ($validated) {
            // حذف الصلاحيات القديمة
            RolePermission::where('account_type', $validated['account_type'])->delete();

            // إضافة الصلاحيات الجديدة
            if (! empty($validated['permissions'])) {
                foreach ($validated['permissions'] as $permissionId) {
                    RolePermission::create([
                        'account_type' => $validated['account_type'],
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        });

        return redirect()->back()->with('success', 'تم تحديث صلاحيات الدور بنجاح');
    }
}
