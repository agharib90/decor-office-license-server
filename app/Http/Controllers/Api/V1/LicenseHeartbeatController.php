<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InvalidLicenseLeaseException;
use App\Exceptions\LicenseSigningException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\HeartbeatLicenseRequest;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Services\Licensing\LicenseLeaseSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LicenseHeartbeatController extends Controller
{
    public function store(
        HeartbeatLicenseRequest $request,
        LicenseLeaseSigner $leaseSigner,
    ): JsonResponse {
        $requestId = (string) Str::uuid();
        $data = $request->validated();

        $installation = LicenseInstallation::query()
            ->with([
                'license.customer:id,status',
                'license.product:id,code,name_ar,name_en,is_active',
                'license.plan:id,code,name_ar,name_en',
                'license.modules' => fn ($query) => $query
                    ->orderBy('sort_order')
                    ->orderBy('id'),
            ])
            ->where('installation_id', $data['installation_id'])
            ->first();

        if ($installation === null) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'INSTALLATION_NOT_FOUND',
                message: 'بيانات التثبيت غير صحيحة.',
                status: 404,
                context: [
                    'reason' => 'installation_not_found',
                    'installation_hint' =>
                        $this->installationHint(
                            $data['installation_id'],
                        ),
                ],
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
                context: ['reason' => 'lease_verification_failed'],
            );
        } catch (LicenseSigningException $exception) {
            report($exception);

            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'SIGNING_UNAVAILABLE',
                message: 'خدمة توقيع الترخيص غير متاحة حاليًا.',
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

        if (
            $installation->status
            !== LicenseInstallation::STATUS_ACTIVE
        ) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'INSTALLATION_UNAVAILABLE',
                message: 'هذا التثبيت غير متاح.',
                status: 403,
                license: $license,
                installation: $installation,
                context: [
                    'reason' => 'installation_status_not_active',
                    'installation_status' =>
                        $installation->status,
                ],
            );
        }

        if (
            $license->customer?->status
            !== Customer::STATUS_ACTIVE
        ) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'CUSTOMER_SUSPENDED',
                message: 'حساب العميل غير متاح.',
                status: 403,
                license: $license,
                installation: $installation,
                context: ['reason' => 'customer_not_active'],
            );
        }

        if (! $license->product?->is_active) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'PRODUCT_INACTIVE',
                message: 'المنتج غير متاح.',
                status: 403,
                license: $license,
                installation: $installation,
                context: ['reason' => 'product_inactive'],
            );
        }

        $dateFailure = $this->dateFailure($license);

        if ($dateFailure !== null) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: $dateFailure['code'],
                message: $dateFailure['message'],
                status: 403,
                license: $license,
                installation: $installation,
                context: ['reason' => $dateFailure['reason']],
            );
        }

        if (! in_array($license->status, [
            License::STATUS_TRIAL,
            License::STATUS_ACTIVE,
            License::STATUS_GRACE,
            License::STATUS_READ_ONLY,
        ], true)) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: match ($license->status) {
                    License::STATUS_SUSPENDED =>
                        'LICENSE_SUSPENDED',
                    License::STATUS_EXPIRED =>
                        'LICENSE_EXPIRED',
                    default => 'LICENSE_UNAVAILABLE',
                },
                message: 'الترخيص غير متاح.',
                status: 403,
                license: $license,
                installation: $installation,
                context: [
                    'reason' => 'license_status_not_allowed',
                    'license_status' => $license->status,
                ],
            );
        }

        try {
            $result = DB::transaction(function () use (
                $request,
                $requestId,
                $data,
                $license,
                $installation,
                $leaseSigner,
            ): array|JsonResponse {
                $lockedInstallation =
                    LicenseInstallation::query()
                        ->lockForUpdate()
                        ->findOrFail($installation->id);

                if (
                    $lockedInstallation->status
                    !== LicenseInstallation::STATUS_ACTIVE
                ) {
                    return $this->failure(
                        request: $request,
                        requestId: $requestId,
                        code: 'INSTALLATION_UNAVAILABLE',
                        message: 'هذا التثبيت غير متاح.',
                        status: 403,
                        license: $license,
                        installation: $lockedInstallation,
                        context: [
                            'reason' =>
                                'installation_status_changed',
                            'installation_status' =>
                                $lockedInstallation->status,
                        ],
                    );
                }

                $seenAt = now();
                $updates = [
                    'first_seen_at' =>
                        $lockedInstallation->first_seen_at
                        ?? $seenAt,
                    'last_seen_at' => $seenAt,
                    'last_ip_address' => $request->ip(),
                ];

                if ($data['machine_name'] !== null) {
                    $updates['machine_name'] =
                        $data['machine_name'];
                }

                if ($data['application_version'] !== null) {
                    $updates['application_version'] =
                        $data['application_version'];
                }

                $lockedInstallation->update($updates);
                $lockedInstallation->refresh();

                $moduleCodes = $license->modules
                    ->pluck('code')
                    ->values()
                    ->all();

                $lease = $leaseSigner->issue(
                    $license,
                    $lockedInstallation,
                    $moduleCodes,
                    $seenAt,
                );

                $license->forceFill([
                    'last_issued_at' => $seenAt,
                ])->save();

                LicenseEvent::query()->create([
                    'customer_id' => $license->customer_id,
                    'license_id' => $license->id,
                    'license_installation_id' =>
                        $lockedInstallation->id,
                    'actor_id' => null,
                    'event_type' => 'heartbeat.succeeded',
                    'outcome' =>
                        LicenseEvent::OUTCOME_SUCCESS,
                    'source' => LicenseEvent::SOURCE_API,
                    'request_id' => $requestId,
                    'ip_address' => $request->ip(),
                    'message' =>
                        'تم استقبال Heartbeat وتجديد Lease.',
                    'context' => [
                        'installation_id' =>
                            $lockedInstallation
                                ->installation_id,
                        'machine_name' =>
                            $lockedInstallation->machine_name,
                        'application_version' =>
                            $lockedInstallation
                                ->application_version,
                        'license_status' => $license->status,
                        'access_mode' =>
                            $this->accessMode($license),
                        'lease_key_id' => $lease['key_id'],
                        'lease_valid_until' =>
                            $lease['valid_until'],
                        'module_codes' => $moduleCodes,
                    ],
                    'occurred_at' => $seenAt,
                ]);

                return [
                    'installation' => $lockedInstallation,
                    'module_codes' => $moduleCodes,
                    'lease' => $lease,
                    'seen_at' => $seenAt,
                ];
            });
        } catch (LicenseSigningException $exception) {
            report($exception);

            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'SIGNING_UNAVAILABLE',
                message: 'خدمة توقيع الترخيص غير متاحة حاليًا.',
                status: 503,
                license: $license,
                installation: $installation,
                context: ['reason' => 'signing_unavailable'],
            );
        }

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'installation_id' =>
                    $result['installation']->installation_id,
                'server_time' =>
                    $result['seen_at']->toIso8601String(),
                'license' => [
                    'license_id' => $license->license_id,
                    'model' => $license->license_model,
                    'status' => $license->status,
                    'access_mode' =>
                        $this->accessMode($license),
                    'max_users' => $license->max_users,
                    'starts_at' =>
                        $license->starts_at?->toIso8601String(),
                    'expires_at' =>
                        $license->expires_at?->toIso8601String(),
                    'grace_ends_at' =>
                        $license->grace_ends_at
                            ?->toIso8601String(),
                    'maintenance_expires_at' =>
                        $license->maintenance_expires_at
                            ?->toIso8601String(),
                    'version_entitlement' =>
                        $license->version_entitlement,
                ],
                'product' => [
                    'code' => $license->product->code,
                    'name' => $license->product->name_ar,
                ],
                'plan' => [
                    'code' => $license->plan?->code,
                    'name' => $license->plan?->name_ar,
                ],
                'modules' => $result['module_codes'],
                'lease' => $result['lease'],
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

    private function dateFailure(License $license): ?array
    {
        $now = now();

        if (
            $license->starts_at !== null
            && $now->lessThan($license->starts_at)
        ) {
            return [
                'code' => 'LICENSE_NOT_STARTED',
                'message' => 'الترخيص لم يبدأ بعد.',
                'reason' => 'license_not_started',
            ];
        }

        if (
            $license->status === License::STATUS_GRACE
            && (
                $license->grace_ends_at === null
                || $now->greaterThan(
                    $license->grace_ends_at,
                )
            )
        ) {
            return [
                'code' => 'GRACE_EXPIRED',
                'message' => 'انتهت فترة السماح للترخيص.',
                'reason' => 'grace_expired',
            ];
        }

        if (
            $license->license_model
                === License::MODEL_SUBSCRIPTION
            && $license->expires_at !== null
            && $now->greaterThan($license->expires_at)
            && ! (
                $license->status === License::STATUS_GRACE
                && $license->grace_ends_at !== null
                && $now->lessThanOrEqualTo(
                    $license->grace_ends_at,
                )
            )
        ) {
            return [
                'code' => 'LICENSE_EXPIRED',
                'message' => 'انتهت صلاحية الترخيص.',
                'reason' => 'license_expired',
            ];
        }

        return null;
    }

    private function accessMode(License $license): string
    {
        return $license->status === License::STATUS_READ_ONLY
            ? 'read_only'
            : 'full';
    }

    private function failure(
        HeartbeatLicenseRequest $request,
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
            'event_type' => 'heartbeat.failed',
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
