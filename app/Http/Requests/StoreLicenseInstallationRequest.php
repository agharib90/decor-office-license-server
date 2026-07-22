<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLicenseInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        return [
            'machine_name' => ['required', 'string', 'max:255'],
            'application_version' => ['nullable', 'string', 'max:80'],
            'last_ip_address' => ['nullable', 'ip', 'max:45'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'machine_name' => trim((string) $this->input('machine_name')),
            'application_version' => $this->filled('application_version')
                ? trim((string) $this->input('application_version'))
                : null,
            'last_ip_address' => $this->filled('last_ip_address')
                ? trim((string) $this->input('last_ip_address'))
                : null,
        ]);
    }

    public function attributes(): array
    {
        return [
            'machine_name' => 'اسم الجهاز أو الخادم',
            'application_version' => 'إصدار التطبيق',
            'last_ip_address' => 'عنوان IP',
        ];
    }
}
