<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product && ($product->user_id === auth()->id() || auth()->user()->account_type === 'admin');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $isDigital = $product?->isDigital() ?? false;

        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'product_type_id' => ['required', 'exists:product_types,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,gif', 'max:5120'],
            'delete_image_ids' => ['nullable', 'string'],
            'digital_email' => $isDigital ? ['sometimes', 'required', 'email', 'max:255'] : ['nullable'],
            'digital_password' => $isDigital ? ['nullable', 'string', 'min:6', 'max:255'] : ['nullable'],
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
            'digital_email.required' => 'البريد الإلكتروني مطلوب للمنتجات الرقمية',
            'digital_email.email' => 'يجب إدخال بريد إلكتروني صحيح',
            'digital_password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل',
        ];
    }
}
