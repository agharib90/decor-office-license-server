<?php

namespace App\Http\Requests\Api\V2;

class HeartbeatLicenseV2Request extends LicenseV2Request
{
    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'integer', 'in:2'],
            'request_id' => ['required', 'uuid'],
            'installation_id' => ['required', 'uuid'],
            'license_id' => ['required', 'uuid'],
            'current_lease_id' => ['required', 'uuid'],
            'current_lease_sequence' => [
                'required',
                'integer',
                'min:1',
            ],
            'current_lease_epoch' => [
                'required',
                'integer',
                'min:1',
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
