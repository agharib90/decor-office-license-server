<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Exceptions\LicenseSigningException;
use App\Http\Requests\Api\ActivateLicenseRequest;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Services\Licensing\LicenseLeaseSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LicenseActivationController extends Controller
{
    public function store(
        ActivateLicenseRequest $request,
        LicenseLeaseSigner $leaseSigner,
    ): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $data = $request->validated();

        $license = License::query()
            ->with([
                'customer:id,status',
                'product:id,code,name_ar,name_en,is_active',
                'plan:id,code,name_ar,name_en',
                'modules' => fn ($query) => $query
                    ->orderBy('sort_order')
                    ->orderBy('id'),
            ])
            ->where('license_id', $data['license_id'])
            ->first();

        if ($license === null) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'LICENSE_NOT_FOUND',
                message: 'بيانات التفعيل غير صحيحة.',
                status: 404,
                context: [
                    'reason' => 'license_not_found',
                    'license_hint' => $this->licenseHint($data['license_id']),
                ],
            );
        }

        if ($license->customer?->status !== Customer::STATUS_ACTIVE) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'CUSTOMER_SUSPENDED',
                message: 'حساب العميل غير متاح للتفعيل.',
                status: 403,
                license: $license,
                context: ['reason' => 'customer_not_active'],
            );
        }

        if (! $license->product?->is_active) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'PRODUCT_INACTIVE',
                message: 'المنتج غير متاح للتفعيل.',
                status: 403,
                license: $license,
                context: ['reason' => 'product_inactive'],
            );
        }

        if (Str::lower($license->product->code) !== $data['product_code']) {
            return $this->failure(
                request: $request,
                requestId: $requestId,
                code: 'PRODUCT_MISMATCH',
                message: 'الترخيص لا يخص هذا المنتج.',
                status: 403,
                license: $license,
                context: [
                    'reason' => 'product_mismatch',
                    'requested_product_code' => $data['product_code'],
                ],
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
                    License::STATUS_SUSPENDED => 'LICENSE_SUSPENDED',
                    License::STATUS_EXPIRED => 'LICENSE_EXPIRED',
                    default => 'LICENSE_UNAVAILABLE',
                },
                message: 'الترخيص غير متاح للتفعيل.',
                status: 403,
                license: $license,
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
                $leaseSigner,
            ): array|JsonResponse {
            $installation = LicenseInstallation::query()
                ->where('installation_id', $data['installation_id'])
                ->lockForUpdate()
                ->first();

            if (
                $installation !== null
                && $installation->license_id !== $license->id
            ) {
                return $this->failure(
                    request: $request,
                    requestId: $requestId,
                    code: 'INSTALLATION_CONFLICT',
                    message: 'معرّف التثبيت مرتبط بترخيص آخر.',
                    status: 409,
                    license: $license,
                    context: [
                        'reason' => 'installation_bound_to_other_license',
                        'installation_id' => $data['installation_id'],
                    ],
                );
            }

            if (
                $installation !== null
                && $installation->status !== LicenseInstallation::STATUS_ACTIVE
            ) {
                return $this->failure(
                    request: $request,
                    requestId: $requestId,
                    code: 'INSTALLATION_UNAVAILABLE',
                    message: 'هذا التثبيت غير متاح لإعادة التفعيل.',
                    status: 403,
                    license: $license,
                    installation: $installation,
                    context: [
                        'reason' => 'installation_status_not_active',
                        'installation_status' => $installation->status,
                    ],
                );
            }

            $created = $installation === null;
            $seenAt = now();

            if ($installation === null) {
                $installation = $license->installations()->create([
                    'installation_id' => $data['installation_id'],
                    'status' => LicenseInstallation::STATUS_ACTIVE,
                    'machine_name' => $data['machine_name'],
                    'application_version' => $data['application_version'],
                    'activated_at' => $seenAt,
                    'first_seen_at' => $seenAt,
                    'last_seen_at' => $seenAt,
                    'last_ip_address' => $request->ip(),
                ]);
            } else {
                $installation->update([
                    'machine_name' => $data['machine_name'],
                    'application_version' => $data['application_version'],
                    'activated_at' => $installation->activated_at ?? $seenAt,
                    'first_seen_at' => $installation->first_seen_at ?? $seenAt,
                    'last_seen_at' => $seenAt,
                    'last_ip_address' => $request->ip(),
                ]);

                $installation->refresh();
            }

            $moduleCodes = $license->modules
                ->pluck('code')
                ->values()
                ->all();
            $lease = $leaseSigner->issue(
                $license,
                $installation,
                $moduleCodes,
                $seenAt,
            );

            LicenseEvent::query()->create([
                'customer_id' => $license->customer_id,
                'license_id' => $license->id,
                'license_installation_id' => $installation->id,
                'actor_id' => null,
                'event_type' => 'activation.succeeded',
                'outcome' => LicenseEvent::OUTCOME_SUCCESS,
                'source' => LicenseEvent::SOURCE_API,
                'request_id' => $requestId,
                'ip_address' => $request->ip(),
                'message' => $created
                    ? 'تم تفعيل تثبيت جديد عبر API.'
                    : 'تم تجديد بيانات التفعيل عبر API.',
                'context' => [
                    'created' => $created,
                    'installation_id' => $installation->installation_id,
                    'machine_name' => $installation->machine_name,
                    'application_version' => $installation->application_version,
                    'product_code' => $license->product->code,
                    'license_status' => $license->status,
                    'access_mode' => $this->accessMode($license),
                    'lease_key_id' => $lease['key_id'],
                    'lease_valid_until' => $lease['valid_until'],
                    'module_codes' => $moduleCodes,
                ],
                'occurred_at' => $seenAt,
            ]);

            return [
                'installation' => $installation,
                'created' => $created,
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
                context: ['reason' => 'signing_unavailable'],
            );
        }

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'installation_id' => $result['installation']->installation_id,
                'created' => $result['created'],
                'server_time' => $result['seen_at']->toIso8601String(),
                'license' => [
                    'license_id' => $license->license_id,
                    'model' => $license->license_model,
                    'status' => $license->status,
                    'access_mode' => $this->accessMode($license),
                    'max_users' => $license->max_users,
                    'starts_at' => $license->starts_at?->toIso8601String(),
                    'expires_at' => $license->expires_at?->toIso8601String(),
                    'grace_ends_at' => $license->grace_ends_at?->toIso8601String(),
                    'maintenance_expires_at' => $license->maintenance_expires_at
                        ?->toIso8601String(),
                    'version_entitlement' => $license->version_entitlement,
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
        ], $result['created'] ? 201 : 200);
    }

    private function dateFailure(License $license): ?array
    {
        $now = now();

        if ($license->starts_at !== null && $now->lessThan($license->starts_at)) {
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
                || $now->greaterThan($license->grace_ends_at)
            )
        ) {
            return [
                'code' => 'GRACE_EXPIRED',
                'message' => 'انتهت فترة السماح للترخيص.',
                'reason' => 'grace_expired',
            ];
        }

        if (
            $license->license_model === License::MODEL_SUBSCRIPTION
            && $license->expires_at !== null
            && $now->greaterThan($license->expires_at)
            && ! (
                $license->status === License::STATUS_GRACE
                && $license->grace_ends_at !== null
                && $now->lessThanOrEqualTo($license->grace_ends_at)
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
        ActivateLicenseRequest $request,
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
            'license_installation_id' => $installation?->id,
            'actor_id' => null,
            'event_type' => 'activation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'request_id' => $requestId,
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => array_merge([
                'error_code' => $code,
                'license_hint' => $this->licenseHint(
                    (string) $request->input('license_id'),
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

    private function licenseHint(string $value): ?string
    {
        return $value === '' ? null : '***'.Str::substr($value, -8);
    }
}
