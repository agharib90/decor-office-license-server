<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InvalidLicenseLeaseException;
use App\Exceptions\LicenseSigningException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DeactivateLicenseRequest;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Services\Licensing\LicenseLeaseSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LicenseDeactivationController extends Controller
{
    public function store(
        DeactivateLicenseRequest $request,
        LicenseLeaseSigner $leaseSigner,
    ): JsonResponse {
        $requestId = (string) Str::uuid();
        $data = $request->validated();

        $installation = LicenseInstallation::query()
            ->with(['license.product:id,code'])
            ->where('installation_id', $data['installation_id'])
            ->first();

        if ($installation === null) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'INSTALLATION_NOT_FOUND',
                message: 'بيانات التثبيت غير صحيحة.',
                status: 404,
                context: ['reason' => 'installation_not_found'],
            );
        }

        $license = $installation->license;

        try {
            $claims = $leaseSigner->verify(
                $data['lease']['payload'],
                $data['lease']['signature'],
            );
        } catch (InvalidLicenseLeaseException $exception) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: $exception->errorCode,
                message: $exception->getMessage(),
                status: 401,
                license: $license,
                installation: $installation,
                context: [
                    'reason' => 'lease_verification_failed',
                ],
            );
        } catch (LicenseSigningException $exception) {
            report($exception);

            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'SIGNING_UNAVAILABLE',
                message: 'خدمة التحقق من الترخيص غير متاحة حاليًا.',
                status: 503,
                license: $license,
                installation: $installation,
                context: ['reason' => 'signing_unavailable'],
            );
        }

        if (! $this->leaseMatches(
            $claims,
            $license,
            $installation,
        )) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'LEASE_MISMATCH',
                message: 'بيانات Lease لا تطابق هذا التثبيت.',
                status: 403,
                license: $license,
                installation: $installation,
                context: ['reason' => 'lease_claims_mismatch'],
            );
        }

        $result = DB::transaction(function () use (
            $request,
            $requestId,
            $data,
            $license,
            $installation,
        ): array|JsonResponse {
            $lockedInstallation =
                LicenseInstallation::query()
                    ->lockForUpdate()
                    ->findOrFail($installation->id);

            if (in_array($lockedInstallation->status, [
                LicenseInstallation::STATUS_REVOKED,
                LicenseInstallation::STATUS_TRANSFERRED,
            ], true)) {
                return $this->failure(
                    request: $request,
                    requestId: $requestId,
                    code: 'INSTALLATION_UNAVAILABLE',
                    message: 'هذا التثبيت لا يمكن إلغاء تفعيله.',
                    status: 403,
                    license: $license,
                    installation: $lockedInstallation,
                    context: [
                        'reason' =>
                            'installation_status_terminal',
                        'installation_status' =>
                            $lockedInstallation->status,
                    ],
                );
            }

            $deactivatedAt = now();
            $previousStatus = $lockedInstallation->status;
            $deactivated = $previousStatus
                === LicenseInstallation::STATUS_ACTIVE;

            $metadata = is_array($lockedInstallation->metadata)
                ? $lockedInstallation->metadata
                : [];

            if ($deactivated) {
                $metadata['deactivation'] = [
                    'deactivated_at' =>
                        $deactivatedAt->toIso8601String(),
                    'reason' => $data['reason'],
                    'source' => 'api',
                ];
            }

            $lockedInstallation->update([
                'status' =>
                    LicenseInstallation::STATUS_DISABLED,
                'last_seen_at' => $deactivatedAt,
                'last_ip_address' => $request->ip(),
                'metadata' => $metadata,
            ]);

            $lockedInstallation->refresh();

            LicenseEvent::query()->create([
                'customer_id' => $license->customer_id,
                'license_id' => $license->id,
                'license_installation_id' =>
                    $lockedInstallation->id,
                'actor_id' => null,
                'event_type' => 'deactivation.succeeded',
                'outcome' => LicenseEvent::OUTCOME_SUCCESS,
                'source' => LicenseEvent::SOURCE_API,
                'request_id' => $requestId,
                'ip_address' => $request->ip(),
                'message' => $deactivated
                    ? 'تم إلغاء تفعيل التثبيت.'
                    : 'التثبيت ملغى التفعيل بالفعل.',
                'context' => [
                    'installation_id' =>
                        $lockedInstallation->installation_id,
                    'previous_status' => $previousStatus,
                    'current_status' =>
                        $lockedInstallation->status,
                    'deactivated' => $deactivated,
                    'idempotent' => ! $deactivated,
                    'reason' => $data['reason'],
                ],
                'occurred_at' => $deactivatedAt,
            ]);

            return [
                'installation' => $lockedInstallation,
                'deactivated' => $deactivated,
                'deactivated_at' => $deactivatedAt,
            ];
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'installation_id' =>
                    $result['installation']->installation_id,
                'status' => $result['installation']->status,
                'deactivated' => $result['deactivated'],
                'server_time' =>
                    $result['deactivated_at']->toIso8601String(),
            ],
            'request_id' => $requestId,
        ]);
    }


    private function leaseMatches(
        array $claims,
        License $license,
        LicenseInstallation $installation,
    ): bool {
        return hash_equals(
            (string) $installation->installation_id,
            (string) ($claims['installation_id'] ?? ''),
        )
            && hash_equals(
                (string) $license->license_id,
                (string) ($claims['license_id'] ?? ''),
            )
            && hash_equals(
                (string) $license->product->code,
                (string) ($claims['product_code'] ?? ''),
            );
    }

    private function failure(
        DeactivateLicenseRequest $request,
        string $requestId,
        string $code,
        string $message,
        int $status,
        ?License $license = null,
        ?LicenseInstallation $installation = null,
        array $context = [],
    ): JsonResponse {
        LicenseEvent::query()->create([
            'customer_id' => $license?->customer_id,
            'license_id' => $license?->id,
            'license_installation_id' =>
                $installation?->id,
            'actor_id' => null,
            'event_type' => 'deactivation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'request_id' => $requestId,
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => array_merge([
                'error_code' => $code,
                'installation_hint' =>
                    $this->installationHint(
                        (string) $request->input(
                            'installation_id',
                        ),
                    ),
            ], $context),
            'occurred_at' => now(),
        ]);

        return response()->json([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
            'request_id' => $requestId,
        ], $status);
    }

    private function installationHint(string $value): ?string
    {
        return $value === ''
            ? null
            : '***'.Str::substr($value, -8);
    }
}
