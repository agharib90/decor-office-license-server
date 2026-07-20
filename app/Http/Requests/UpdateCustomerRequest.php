<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');

        return [
            'customer_code' => ['required', 'string', 'max:40', Rule::unique('customers', 'customer_code')->ignore($customer)],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'alternate_phone' => ['nullable', 'string', 'max:40'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in([Customer::STATUS_ACTIVE, Customer::STATUS_SUSPENDED])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'customer_code' => Str::upper(trim((string) $this->input('customer_code'))),
            'email' => $this->filled('email')
                ? Str::lower(trim((string) $this->input('email')))
                : null,
        ]);
    }

    public function attributes(): array
    {
        return [
            'customer_code' => 'كود العميل',
            'name' => 'اسم العميل',
            'contact_name' => 'اسم مسؤول التواصل',
            'email' => 'البريد الإلكتروني',
            'phone' => 'رقم الهاتف',
            'alternate_phone' => 'رقم الهاتف البديل',
            'tax_number' => 'الرقم الضريبي',
            'address' => 'العنوان',
            'notes' => 'الملاحظات',
            'status' => 'حالة العميل',
        ];
    }
}
