<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'code')->ignore($product),
            ],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::slug(trim((string) $this->input('code'))),
            'name_ar' => trim((string) $this->input('name_ar')),
            'name_en' => $this->filled('name_en')
                ? trim((string) $this->input('name_en'))
                : null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function attributes(): array
    {
        return [
            'code' => 'كود المنتج',
            'name_ar' => 'اسم المنتج بالعربية',
            'name_en' => 'اسم المنتج بالإنجليزية',
            'is_active' => 'حالة المنتج',
        ];
    }
}
