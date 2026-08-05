<?php

namespace App\Http\Requests\Api\V2;

class LicenseTransferStatusV2Request extends LicenseV2Request
{
    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'integer', 'in:2'],
            'request_id' => ['required', 'uuid'],
            'transfer_id' => ['required', 'uuid'],
            'claim_token' => ['required', 'string', 'min:32', 'max:255'],
        ];
    }
}
