<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueOfflineLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'uuid'],
            'license_id' => [
                'required',
                'integer',
                'exists:licenses,id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'license_id.required' => 'يجب اختيار الترخيص المراد ربطه بالطلب.',
            'license_id.integer' => 'الترخيص المختار غير صالح.',
            'license_id.exists' => 'الترخيص المختار غير موجود.',
        ];
    }
}
