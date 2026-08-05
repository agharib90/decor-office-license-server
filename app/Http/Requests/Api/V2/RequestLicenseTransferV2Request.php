<?php

namespace App\Http\Requests\Api\V2;

class RequestLicenseTransferV2Request extends LicenseV2Request
{
    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'integer', 'in:2'],
            'request_id' => ['required', 'uuid'],
            'idempotency_key' => ['required', 'uuid'],
            'license_id' => ['required', 'uuid'],
            'old_installation_id' => ['required', 'uuid'],
            'new_installation_id' => ['required', 'uuid', 'different:old_installation_id'],
            'device_public_key' => ['required', 'string', 'size:44'],
            'device_key_id' => ['required', 'string', 'max:100'],
            'device_fingerprint' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/'],
            'application_version' => ['nullable', 'string', 'max:80'],
            'machine_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
            'evidence' => ['required', 'array'],
            'evidence.restore_id' => ['required', 'uuid'],
            'evidence.restore_journal_hash' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/'],
            'evidence.backup_origin' => ['required', 'array'],
            'evidence.backup_origin.record_id' => ['nullable', 'uuid'],
            'evidence.backup_origin.created_at' => ['nullable', 'date'],
        ];
    }
}
