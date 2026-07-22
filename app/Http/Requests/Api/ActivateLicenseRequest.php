<?php

namespace App\Http\Requests\Api;

use App\Models\License;
use App\Models\LicenseEvent;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

class ActivateLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'license_id' => ['required', 'uuid'],
            'installation_id' => ['required', 'uuid'],
            'product_code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/',
            ],
            'machine_name' => ['required', 'string', 'max:255'],
            'application_version' => ['nullable', 'string', 'max:80'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'license_id' => Str::lower(trim((string) $this->input('license_id'))),
            'installation_id' => Str::lower(trim((string) $this->input('installation_id'))),
            'product_code' => Str::lower(trim((string) $this->input('product_code'))),
            'machine_name' => trim((string) $this->input('machine_name')),
            'application_version' => $this->filled('application_version')
                ? trim((string) $this->input('application_version'))
                : null,
        ]);
    }

    protected function failedValidation(Validator $validator): void
    {
        $requestId = (string) Str::uuid();
        $candidateLicenseId = (string) $this->input('license_id');
        $license = null;

        if (Str::isUuid($candidateLicenseId)) {
            $license = License::query()
                ->where('license_id', $candidateLicenseId)
                ->first(['id', 'customer_id', 'license_id']);
        }

        LicenseEvent::query()->create([
            'customer_id' => $license?->customer_id,
            'license_id' => $license?->id,
            'actor_id' => null,
            'event_type' => 'activation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'request_id' => $requestId,
            'ip_address' => $this->ip(),
            'message' => 'فشل طلب التفعيل بسبب بيانات غير صالحة.',
            'context' => [
                'reason' => 'validation_failed',
                'fields' => array_keys($validator->errors()->toArray()),
                'license_hint' => $this->licenseHint($candidateLicenseId),
            ],
            'occurred_at' => now(),
        ]);

        throw new HttpResponseException(response()->json([
            'success' => false,
            'error' => [
                'code' => 'VALIDATION_FAILED',
                'message' => 'بيانات طلب التفعيل غير صالحة.',
                'fields' => $validator->errors(),
            ],
            'request_id' => $requestId,
        ], 422));
    }

    private function licenseHint(string $value): ?string
    {
        return $value === '' ? null : '***'.Str::substr($value, -8);
    }
}
