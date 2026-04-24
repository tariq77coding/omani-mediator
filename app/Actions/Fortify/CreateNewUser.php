<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(
        protected ProfilePhotoService $photoService
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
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
            'account_type' => ['required', 'in:normal,assistant,admin,site_admin'],
            'password' => $this->passwordRules(),
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
        ];

        // التحقق من صورة الملف الشخصي فقط إذا كانت موجودة
        if (request()->hasFile('profile_photo')) {
            $rules['profile_photo'] = ['image', 'mimes:jpg,jpeg,png,gif', 'max:5120'];
        } else {
            $rules['profile_photo'] = ['nullable'];
        }

        // التحقق من أن site_admin يمكن إنشاؤه فقط من واجهة الإدارة
        if (isset($input['account_type']) && $input['account_type'] === 'site_admin') {
            $user = auth()->user();
            if (! $user || ! $user->isSiteAdmin()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'account_type' => 'لا يمكن إنشاء حساب مدير موقع إلا من قبل مدير موقع آخر',
                ]);
            }
        }

        Validator::make($input, $rules, [
            'name.min' => 'الاسم يجب أن يكون 3 أحرف على الأقل',
            'phone.unique' => 'رقم الجوال مستخدم مسبقاً',
            'account_type.in' => 'نوع الحساب غير صحيح',
            'profile_photo.image' => 'يجب أن يكون الملف صورة',
            'profile_photo.mimes' => 'نوع الملف يجب أن يكون: jpg, jpeg, png, أو gif فقط',
            'profile_photo.max' => 'حجم الصورة يجب أن يكون أقل من 5MB',
        ])->validate();

        $profilePhotoPath = null;
        $photo = request()->file('profile_photo');
        if ($photo && $photo instanceof UploadedFile) {
            try {
                $profilePhotoPath = $this->photoService->uploadAndProcess($photo);
            } catch (\Exception $e) {
                \Log::warning('Failed to upload profile photo during registration', [
                    'error' => $e->getMessage(),
                ]);
                // نستمر بدون الصورة
            }
        }

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'phone' => isset($input['phone']) && ! empty($input['phone']) ? '+968'.$input['phone'] : null,
            'account_type' => $input['account_type'] ?? 'normal',
            'profile_photo_path' => $profilePhotoPath,
            'password' => Hash::make($input['password']),
        ]);
    }
}
