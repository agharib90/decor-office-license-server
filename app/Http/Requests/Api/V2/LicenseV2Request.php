<?php

namespace App\Http\Requests\Api\V2;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

abstract class LicenseV2Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach ([
            'request_id',
            'installation_id',
            'license_id',
            'current_lease_id',
            'idempotency_key',
            'old_installation_id',
            'new_installation_id',
            'transfer_id',
        ] as $field) {
            if ($this->filled($field)) {
                $normalized[$field] = Str::lower(
                    trim((string) $this->input($field)),
                );
            }
        }

        foreach ([
            'product_code',
            'device_public_key',
            'device_key_id',
            'device_fingerprint',
            'client_time',
            'application_version',
            'machine_name',
            'reason',
        ] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $normalized[$field] = is_string($value)
                    ? trim($value)
                    : $value;
            }
        }

        if (isset($normalized['product_code'])) {
            $normalized['product_code'] = Str::lower(
                $normalized['product_code'],
            );
        }

        if (isset($normalized['device_fingerprint'])) {
            $normalized['device_fingerprint'] = Str::lower(
                $normalized['device_fingerprint'],
            );
        }

        $this->merge($normalized);
    }

    protected function failedValidation(Validator $validator): void
    {
        $candidate = (string) ($this->input('request_id')
            ?: $this->header('X-License-Request-ID', ''));
        $requestId = Str::isUuid($candidate)
            ? Str::lower($candidate)
            : (string) Str::uuid();

        throw new HttpResponseException(response()->json([
            'success' => false,
            'request_id' => $requestId,
            'error' => [
                'code' => 'VALIDATION_FAILED',
                'message' => 'The licensing request is invalid.',
                'fields' => $validator->errors()->toArray(),
                'retryable' => false,
            ],
        ], 422, ['X-License-Request-ID' => $requestId]));
    }
}
