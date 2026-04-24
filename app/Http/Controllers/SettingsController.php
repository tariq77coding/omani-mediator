<?php

namespace App\Http\Controllers;

use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function __construct(
        protected ProfilePhotoService $photoService
    ) {}

    public function index()
    {
        return view('admin.settings');
    }

    public function updateProfile(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:20'],
        ], [
            'name.required' => 'الاسم مطلوب',
            'name.min' => 'الاسم يجب أن يكون 3 أحرف على الأقل',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.unique' => 'البريد الإلكتروني مستخدم مسبقاً',
        ]);

        $user->update($validated);

        return back()->with('success', 'تم تحديث الملف الشخصي بنجاح');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ], [
            'avatar.required' => 'الصورة مطلوبة',
            'avatar.image' => 'يجب أن يكون الملف صورة',
            'avatar.mimes' => 'نوع الملف يجب أن يكون: jpg, jpeg, png, gif, أو webp',
            'avatar.max' => 'حجم الصورة يجب أن يكون أقل من 5MB',
        ]);

        $user = auth()->user();

        try {
            // استخدام ProfilePhotoService لمعالجة الصورة
            $photoPath = $this->photoService->uploadAndProcess($request->file('avatar'), $user);

            if ($photoPath) {
                return back()->with('success', 'تم تحديث الصورة بنجاح');
            }

            return back()->withErrors(['avatar' => 'فشل في رفع الصورة']);
        } catch (\Exception $e) {
            \Log::error('Failed to update avatar', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['avatar' => 'حدث خطأ أثناء رفع الصورة: '.$e->getMessage()]);
        }
    }

    public function deleteAvatar(Request $request)
    {
        $user = auth()->user();

        try {
            if (! $user->profile_photo_path) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا توجد صورة للحذف',
                ], 404);
            }

            // لا نحذف صور Google (الروابط الخارجية)
            if (str_starts_with($user->profile_photo_path, 'http://') ||
                str_starts_with($user->profile_photo_path, 'https://')) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن حذف صورة Google',
                ], 400);
            }

            // حذف الصورة باستخدام ProfilePhotoService
            $this->photoService->deletePhoto($user->profile_photo_path);
            $user->update(['profile_photo_path' => null]);

            return response()->json([
                'success' => true,
                'message' => 'تم حذف الصورة بنجاح',
            ]);
        } catch (\Exception $e) {
            \Log::error('Failed to delete avatar', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء حذف الصورة: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.required' => 'كلمة المرور الحالية مطلوبة',
            'password.required' => 'كلمة المرور الجديدة مطلوبة',
            'password.confirmed' => 'كلمات المرور غير متطابقة',
            'password.min' => 'كلمة المرور يجب أن تكون 8 أحرف على الأقل',
        ]);

        $user = auth()->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة']);
        }

        $user->update(['password' => Hash::make($validated['password'])]);

        return back()->with('success', 'تم تغيير كلمة المرور بنجاح');
    }
}
