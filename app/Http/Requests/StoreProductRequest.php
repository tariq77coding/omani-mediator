<?php

namespace App\Http\Requests;

use App\Models\ProductType;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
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
        $productType = ProductType::find($this->product_type_id);
        $isDigital = $productType?->is_digital ?? false;

        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'product_type_id' => ['required', 'exists:product_types,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,gif', 'max:5120'],
            'digital_email' => $isDigital ? ['required', 'email', 'max:255'] : ['nullable'],
            'digital_password' => $isDigital ? ['required', 'string', 'min:6', 'max:255'] : ['nullable'],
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
            'images.max' => 'يمكن رفع حد أقصى 3 صور فقط',
            'name.required' => 'اسم المنتج مطلوب',
            'name.min' => 'اسم المنتج يجب أن يكون 3 أحرف على الأقل',
            'price.required' => 'السعر مطلوب',
            'product_type_id.required' => 'نوع المنتج مطلوب',
            'digital_email.required' => 'البريد الإلكتروني مطلوب للمنتجات الرقمية',
            'digital_email.email' => 'يجب إدخال بريد إلكتروني صحيح',
            'digital_password.required' => 'كلمة المرور مطلوبة للمنتجات الرقمية',
            'digital_password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل',
        ];
    }
}
