<?php

namespace App\Http\Requests\Api;

use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

class HeartbeatLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'uuid'],
            'lease' => ['required', 'array'],
            'lease.payload' => [
                'required',
                'string',
                'max:20000',
            ],
            'lease.signature' => [
                'required',
                'string',
                'max:512',
            ],
            'machine_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'application_version' => [
                'nullable',
                'string',
                'max:80',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'installation_id' => Str::lower(
                trim((string) $this->input('installation_id')),
            ),
            'machine_name' => $this->filled('machine_name')
                ? trim((string) $this->input('machine_name'))
                : null,
            'application_version' => $this->filled('application_version')
                ? trim((string) $this->input('application_version'))
                : null,
        ]);
    }

    protected function failedValidation(Validator $validator): void
    {
        $requestId = (string) Str::uuid();
        $candidateInstallationId =
            (string) $this->input('installation_id');
        $installation = null;

        if (Str::isUuid($candidateInstallationId)) {
            $installation = LicenseInstallation::query()
                ->with('license:id,customer_id')
                ->where(
                    'installation_id',
                    $candidateInstallationId,
                )
                ->first(['id', 'license_id', 'installation_id']);
        }

        LicenseEvent::query()->create([
            'customer_id' =>
                $installation?->license?->customer_id,
            'license_id' => $installation?->license_id,
            'license_installation_id' => $installation?->id,
            'actor_id' => null,
            'event_type' => 'heartbeat.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'request_id' => $requestId,
            'ip_address' => $this->ip(),
            'message' =>
                'فشل طلب Heartbeat بسبب بيانات غير صالحة.',
            'context' => [
                'reason' => 'validation_failed',
                'fields' => array_keys(
                    $validator->errors()->toArray(),
                ),
                'installation_hint' => $this->installationHint(
                    $candidateInstallationId,
                ),
            ],
            'occurred_at' => now(),
        ]);

        throw new HttpResponseException(response()->json([
            'success' => false,
            'error' => [
                'code' => 'VALIDATION_FAILED',
                'message' =>
                    'بيانات طلب Heartbeat غير صالحة.',
                'fields' => $validator->errors(),
            ],
            'request_id' => $requestId,
        ], 422));
    }

    private function installationHint(string $value): ?string
    {
        return $value === ''
            ? null
            : '***'.Str::substr($value, -8);
    }
}
