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
            'hardware_identity' => ['nullable', 'array:schema_version,provider,provider_version,platform,components'],
            'hardware_identity.schema_version' => ['required_with:hardware_identity', 'integer', 'in:1'],
            'hardware_identity.provider' => ['required_with:hardware_identity', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'hardware_identity.provider_version' => ['required_with:hardware_identity', 'string', 'max:40'],
            'hardware_identity.platform' => ['required_with:hardware_identity', 'string', 'in:windows,linux,unknown'],
            'hardware_identity.components' => ['required_with:hardware_identity', 'array:product_uuid,board_serial,bios_serial,system_disk_serial,machine_id'],
            'hardware_identity.components.*' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
