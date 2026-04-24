<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreComplaintRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'product_id' => ['nullable', 'exists:products,id'],
            'complained_against_user_id' => ['nullable', 'exists:users,id'],
            'priority' => ['required', 'in:low,medium,high,urgent'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject.required' => 'موضوع الشكوى مطلوب',
            'subject.min' => 'موضوع الشكوى يجب أن يكون 5 أحرف على الأقل',
            'description.required' => 'وصف الشكوى مطلوب',
            'description.min' => 'وصف الشكوى يجب أن يكون 10 أحرف على الأقل',
            'priority.required' => 'الأولوية مطلوبة',
        ];
    }
}
