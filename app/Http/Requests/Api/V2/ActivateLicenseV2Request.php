<?php

namespace App\Http\Requests\Api\V2;

class ActivateLicenseV2Request extends LicenseV2Request
{
    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'integer', 'in:2'],
            'request_id' => ['required', 'uuid'],
            'installation_id' => ['required', 'uuid'],
            'license_id' => ['required', 'uuid'],
            'product_code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9][a-z0-9_-]*$/',
            ],
            'device_public_key' => ['required', 'string', 'max:64'],
            'device_key_id' => ['required', 'string', 'max:100'],
            'device_fingerprint' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'client_time' => ['required', 'date'],
            'application_version' => [
                'nullable',
                'string',
                'max:80',
            ],
            'machine_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
