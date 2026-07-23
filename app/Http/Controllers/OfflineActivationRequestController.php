<?php

namespace App\Http\Controllers;

use App\Exceptions\OfflineActivationException;
use App\Http\Requests\ImportOfflineActivationRequest;
use App\Http\Requests\IssueOfflineLicenseRequest;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use App\Models\Product;
use App\Services\Licensing\OfflineActivationCipher;
use App\Services\Licensing\OfflineLicenseIssuer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OfflineActivationRequestController extends Controller
{
    private const STATUS_LABELS = [
        OfflineActivationRequest::STATUS_PENDING =>
            'قيد المراجعة',
        OfflineActivationRequest::STATUS_ISSUED =>
            'تم إصدار الرخصة',
        OfflineActivationRequest::STATUS_REJECTED =>
            'مرفوض',
        OfflineActivationRequest::STATUS_CANCELLED =>
            'ملغى',
    ];

    private const DEPLOYMENT_LABELS = [
        License::DEPLOYMENT_LOCAL_HARDWARE =>
            'نسخة محلية مرتبطة بالجهاز',
        License::DEPLOYMENT_HOSTED_MANAGED =>
            'استضافة مُدارة',
        License::DEPLOYMENT_HOSTED_CUSTOMER_SERVER =>
            'استضافة على خادم العميل',
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $productId = $request->integer('product_id');

        $activationRequests = OfflineActivationRequest::query()
            ->with([
                'product:id,code,name_ar',
                'importedBy:id,name',
                'license.customer:id,customer_code,name',
            ])
            ->when(
                $search !== '',
                function (Builder $query) use ($search): void {
                    $query->where(
                        function (Builder $query) use ($search): void {
                            $query
                                ->where(
                                    'request_id',
                                    'like',
                                    "%{$search}%",
                                )
                                ->orWhere(
                                    'installation_id',
                                    'like',
                                    "%{$search}%",
                                )
                                ->orWhere(
                                    'machine_name',
                                    'like',
                                    "%{$search}%",
                                )
                                ->orWhereHas(
                                    'product',
                                    function (Builder $query) use ($search): void {
                                        $query
                                            ->where(
                                                'code',
                                                'like',
                                                "%{$search}%",
                                            )
                                            ->orWhere(
                                                'name_ar',
                                                'like',
                                                "%{$search}%",
                                            );
                                    },
                                );
                        },
                    );
                },
            )
            ->when(
                array_key_exists($status, self::STATUS_LABELS),
                fn (Builder $query) =>
                    $query->where('status', $status),
            )
            ->when(
                $productId > 0,
                fn (Builder $query) =>
                    $query->where('product_id', $productId),
            )
            ->latest('imported_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $products = Product::query()
            ->orderBy('name_ar')
            ->get(['id', 'code', 'name_ar']);

        return view('vendor.offline-activation-requests.index', [
            'activationRequests' => $activationRequests,
            'products' => $products,
            'search' => $search,
            'status' => $status,
            'productId' => $productId,
            'statusLabels' => self::STATUS_LABELS,
            'deploymentLabels' => self::DEPLOYMENT_LABELS,
        ]);
    }

    public function create(
        OfflineActivationCipher $cipher,
    ): View {
        return view('vendor.offline-activation-requests.create', [
            'serverKeyId' => $cipher->keyId(),
        ]);
    }

    public function store(
        ImportOfflineActivationRequest $request,
        OfflineActivationCipher $cipher,
    ): RedirectResponse {
        $file = $request->file('activation_file');

        if (! $file instanceof UploadedFile) {
            return back()->withErrors([
                'activation_file' =>
                    'تعذّرت قراءة ملف طلب التفعيل.',
            ]);
        }

        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            return back()->withErrors([
                'activation_file' =>
                    'تعذّرت قراءة ملف طلب التفعيل.',
            ]);
        }

        $contents = file_get_contents($realPath);

        if ($contents === false || trim($contents) === '') {
            return back()->withErrors([
                'activation_file' =>
                    'ملف طلب التفعيل فارغ أو غير قابل للقراءة.',
            ]);
        }

        $fileHash = hash('sha256', $contents);

        try {
            $payload = $cipher->decryptActivationRequest($contents);
        } catch (OfflineActivationException $exception) {
            $this->recordFailure(
                request: $request,
                eventType: 'offline_activation_request.import_failed',
                message: 'فشل استيراد ملف طلب التفعيل المشفّر.',
                requestId: null,
                context: [
                    'error_code' => $exception->errorCode,
                    'file_sha256' => $fileHash,
                    'original_name' =>
                        $file->getClientOriginalName(),
                ],
            );

            return back()->withErrors([
                'activation_file' => $exception->getMessage(),
            ]);
        }

        $productCode = trim((string) $payload['product_code']);
        $product = Product::query()
            ->whereRaw(
                'LOWER(code) = ?',
                [Str::lower($productCode)],
            )
            ->first();

        if ($product === null) {
            $this->recordFailure(
                request: $request,
                eventType: 'offline_activation_request.product_unknown',
                message: 'تم رفض طلب تفعيل لمنتج غير مسجل.',
                requestId: (string) $payload['request_id'],
                context: [
                    'product_code' => $productCode,
                    'installation_id' =>
                        (string) $payload['installation_id'],
                    'file_sha256' => $fileHash,
                ],
            );

            return back()->withErrors([
                'activation_file' =>
                    'المنتج الموجود داخل طلب التفعيل غير مسجل في الخادم.',
            ]);
        }

        $duplicate = OfflineActivationRequest::query()
            ->where('request_id', $payload['request_id'])
            ->orWhere('file_sha256', $fileHash)
            ->first();

        if ($duplicate !== null) {
            $this->recordFailure(
                request: $request,
                eventType: 'offline_activation_request.duplicate',
                message: 'تم رفض طلب تفعيل مكرر.',
                requestId: (string) $payload['request_id'],
                context: [
                    'existing_request_database_id' => $duplicate->id,
                    'installation_id' =>
                        (string) $payload['installation_id'],
                    'file_sha256' => $fileHash,
                ],
            );

            return back()->withErrors([
                'activation_file' =>
                    'تم استيراد طلب التفعيل هذا من قبل.',
            ]);
        }

        $activationRequest = DB::transaction(
            function () use (
                $request,
                $payload,
                $product,
                $fileHash,
                $cipher,
            ): OfflineActivationRequest {
                $activationRequest =
                    OfflineActivationRequest::query()->create([
                        'request_id' =>
                            (string) $payload['request_id'],
                        'installation_id' =>
                            (string) $payload['installation_id'],
                        'product_id' => $product->id,
                        'imported_by' => $request->user()?->id,
                        'status' =>
                            OfflineActivationRequest::STATUS_PENDING,
                        'deployment_mode' =>
                            (string) $payload['deployment_mode'],
                        'machine_name' =>
                            $payload['machine_name'] ?? null,
                        'application_version' =>
                            $payload['application_version'] ?? null,
                        'device_fingerprint' =>
                            strtolower(
                                (string) $payload['device_fingerprint'],
                            ),
                        'device_public_key' =>
                            (string) $payload['device_public_key'],
                        'file_sha256' => $fileHash,
                        'generated_at' =>
                            (string) $payload['generated_at'],
                        'imported_at' => now(),
                        'payload' => $payload,
                    ]);

                LicenseEvent::query()->create([
                    'actor_id' => $request->user()?->id,
                    'event_type' =>
                        'offline_activation_request.imported',
                    'outcome' => LicenseEvent::OUTCOME_SUCCESS,
                    'source' => LicenseEvent::SOURCE_PORTAL,
                    'request_id' => $activationRequest->request_id,
                    'ip_address' => $request->ip(),
                    'message' =>
                        'تم استيراد طلب التفعيل المشفّر بنجاح.',
                    'context' => [
                        'offline_activation_request_id' =>
                            $activationRequest->id,
                        'installation_id' =>
                            $activationRequest->installation_id,
                        'product_id' => $product->id,
                        'product_code' => $product->code,
                        'deployment_mode' =>
                            $activationRequest->deployment_mode,
                        'device_key_id' =>
                            $cipher->recipientKeyIdFromBase64(
                                $activationRequest->device_public_key,
                            ),
                        'file_sha256' => $fileHash,
                    ],
                    'occurred_at' => now(),
                ]);

                return $activationRequest;
            },
        );

        return redirect()
            ->route(
                'vendor.offline-activation-requests.show',
                $activationRequest,
            )
            ->with(
                'success',
                'تم فك تشفير طلب التفعيل وحفظه للمراجعة.',
            );
    }

    public function show(
        OfflineActivationRequest $offlineActivationRequest,
        OfflineActivationCipher $cipher,
    ): View {
        $offlineActivationRequest->load([
            'product',
            'importedBy',
            'license.customer',
            'license.plan',
            'installation',
            'issuedBy',
        ]);

        $licenseOptions = collect();

        if (
            $offlineActivationRequest->status
            === OfflineActivationRequest::STATUS_PENDING
        ) {
            $licenseOptions = License::query()
                ->with([
                    'customer:id,customer_code,name,status',
                    'plan:id,code,name_ar',
                ])
                ->where(
                    'product_id',
                    $offlineActivationRequest->product_id,
                )
                ->where(
                    'deployment_mode',
                    $offlineActivationRequest->deployment_mode,
                )
                ->whereIn('status', $this->issuableStatuses())
                ->latest('id')
                ->get()
                ->filter(
                    fn (License $license): bool =>
                        $this->licenseIssuanceError(
                            $license,
                            $offlineActivationRequest,
                        ) === null,
                )
                ->values();
        }

        return view('vendor.offline-activation-requests.show', [
            'activationRequest' => $offlineActivationRequest,
            'licenseOptions' => $licenseOptions,
            'statusLabels' => self::STATUS_LABELS,
            'deploymentLabels' => self::DEPLOYMENT_LABELS,
            'deviceKeyId' => $cipher->recipientKeyIdFromBase64(
                $offlineActivationRequest->device_public_key,
            ),
        ]);
    }

    public function issue(
        IssueOfflineLicenseRequest $request,
        OfflineActivationRequest $offlineActivationRequest,
        OfflineLicenseIssuer $issuer,
        OfflineActivationCipher $cipher,
    ): RedirectResponse {
        $selectedLicenseId = $request->integer('license_id');

        try {
            DB::transaction(function () use (
                $request,
                $offlineActivationRequest,
                $selectedLicenseId,
                $issuer,
                $cipher,
            ): void {
                $lockedRequest = OfflineActivationRequest::query()
                    ->whereKey($offlineActivationRequest->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $lockedRequest->status
                    !== OfflineActivationRequest::STATUS_PENDING
                ) {
                    throw ValidationException::withMessages([
                        'license_id' =>
                            'تمت معالجة طلب التفعيل هذا من قبل.',
                    ]);
                }

                $license = License::query()
                    ->with([
                        'customer',
                        'product',
                        'plan',
                        'modules',
                    ])
                    ->whereKey($selectedLicenseId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $issuanceError = $this->licenseIssuanceError(
                    $license,
                    $lockedRequest,
                );

                if ($issuanceError !== null) {
                    throw ValidationException::withMessages([
                        'license_id' => $issuanceError,
                    ]);
                }

                $deviceKeyId = $cipher->recipientKeyIdFromBase64(
                    $lockedRequest->device_public_key,
                );
                $installation = LicenseInstallation::query()
                    ->where(
                        'installation_id',
                        $lockedRequest->installation_id,
                    )
                    ->lockForUpdate()
                    ->first();

                if ($installation !== null) {
                    $this->assertReusableInstallation(
                        $installation,
                        $license,
                        $lockedRequest,
                        $deviceKeyId,
                    );

                    $metadata = array_merge(
                        $installation->metadata ?? [],
                        $this->installationMetadata(
                            $lockedRequest,
                            $deviceKeyId,
                        ),
                    );

                    $installation->update([
                        'machine_name' =>
                            $lockedRequest->machine_name,
                        'application_version' =>
                            $lockedRequest->application_version,
                        'metadata' => $metadata,
                    ]);
                } else {
                    $installation = $license->installations()->create([
                        'installation_id' =>
                            $lockedRequest->installation_id,
                        'status' =>
                            LicenseInstallation::STATUS_ACTIVE,
                        'machine_name' =>
                            $lockedRequest->machine_name,
                        'application_version' =>
                            $lockedRequest->application_version,
                        'activated_at' => now(),
                        'first_seen_at' => now(),
                        'metadata' => $this->installationMetadata(
                            $lockedRequest,
                            $deviceKeyId,
                        ),
                    ]);
                }

                $package = $issuer->issue(
                    $license,
                    $installation,
                    $lockedRequest,
                );
                $issuedAt = now();

                $lockedRequest->update([
                    'status' =>
                        OfflineActivationRequest::STATUS_ISSUED,
                    'license_id' => $license->id,
                    'license_installation_id' => $installation->id,
                    'issued_by' => $request->user()?->id,
                    'issued_at' => $issuedAt,
                    'license_filename' => $package['filename'],
                    'license_file_sha256' => $package['sha256'],
                    'issued_file_contents' =>
                        $package['contents'],
                ]);

                $license->update([
                    'last_issued_at' => $issuedAt,
                ]);

                LicenseEvent::query()->create([
                    'customer_id' => $license->customer_id,
                    'license_id' => $license->id,
                    'license_installation_id' => $installation->id,
                    'actor_id' => $request->user()?->id,
                    'event_type' => 'offline_license.issued',
                    'outcome' => LicenseEvent::OUTCOME_SUCCESS,
                    'source' => LicenseEvent::SOURCE_PORTAL,
                    'request_id' => $lockedRequest->request_id,
                    'ip_address' => $request->ip(),
                    'message' =>
                        'تم إصدار ملف رخصة Offline مشفّر وموقّع.',
                    'context' => [
                        'offline_activation_request_id' =>
                            $lockedRequest->id,
                        'installation_id' =>
                            $installation->installation_id,
                        'license_file_sha256' =>
                            $package['sha256'],
                        'license_filename' =>
                            $package['filename'],
                        'signing_key_id' =>
                            $package['signing_key_id'],
                        'device_key_id' =>
                            $package['device_key_id'],
                        'deployment_mode' =>
                            $lockedRequest->deployment_mode,
                    ],
                    'occurred_at' => $issuedAt,
                ]);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            $this->recordFailure(
                request: $request,
                eventType: 'offline_license.issue_failed',
                message: 'فشل إصدار ملف الرخصة المشفّر.',
                requestId: $offlineActivationRequest->request_id,
                context: [
                    'offline_activation_request_id' =>
                        $offlineActivationRequest->id,
                    'selected_license_id' => $selectedLicenseId,
                    'error_class' => $exception::class,
                ],
            );

            return back()->withErrors([
                'license_id' =>
                    'تعذّر إصدار ملف الرخصة. راجع المفاتيح وسجل التطبيق.',
            ]);
        }

        return redirect()
            ->route(
                'vendor.offline-activation-requests.show',
                $offlineActivationRequest,
            )
            ->with(
                'success',
                'تم إصدار الرخصة بنجاح. أصبح الملف جاهزًا للتنزيل.',
            );
    }

    public function download(
        OfflineActivationRequest $offlineActivationRequest,
    ): StreamedResponse {
        if (
            $offlineActivationRequest->status
                !== OfflineActivationRequest::STATUS_ISSUED
            || ! is_string(
                $offlineActivationRequest->issued_file_contents,
            )
            || $offlineActivationRequest->license_filename === null
        ) {
            abort(404);
        }

        $contents =
            $offlineActivationRequest->issued_file_contents;

        if (! hash_equals(
            (string) $offlineActivationRequest->license_file_sha256,
            hash('sha256', $contents),
        )) {
            abort(409, 'بصمة ملف الرخصة المحفوظ لا تتطابق.');
        }

        return response()->streamDownload(
            static function () use ($contents): void {
                echo $contents;
            },
            $offlineActivationRequest->license_filename,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' =>
                    'private, no-store, no-cache, must-revalidate',
            ],
        );
    }

    private function issuableStatuses(): array
    {
        return [
            License::STATUS_TRIAL,
            License::STATUS_ACTIVE,
            License::STATUS_GRACE,
            License::STATUS_READ_ONLY,
        ];
    }

    private function licenseIssuanceError(
        License $license,
        OfflineActivationRequest $activationRequest,
    ): ?string {
        if ($license->product_id !== $activationRequest->product_id) {
            return 'الترخيص المختار لا يخص المنتج الموجود داخل طلب التفعيل.';
        }

        if (! hash_equals(
            $activationRequest->deployment_mode,
            $license->deployment_mode,
        )) {
            return 'نوع تشغيل الترخيص لا يطابق نوع تشغيل طلب التفعيل.';
        }

        if (! in_array(
            $license->status,
            $this->issuableStatuses(),
            true,
        )) {
            return 'حالة الترخيص الحالية لا تسمح بإصدار ملف رخصة.';
        }

        if (
            $license->customer === null
            || $license->customer->status
                !== Customer::STATUS_ACTIVE
        ) {
            return 'حساب العميل المرتبط بالترخيص غير نشط.';
        }

        if (
            $license->product === null
            || ! $license->product->is_active
        ) {
            return 'المنتج المرتبط بالترخيص غير نشط.';
        }

        $now = now();

        if (
            $license->starts_at === null
            || $license->starts_at->isFuture()
        ) {
            return 'لم تبدأ صلاحية الترخيص المختار بعد.';
        }

        if ($license->status === License::STATUS_GRACE) {
            if (
                $license->grace_ends_at === null
                || $license->grace_ends_at->lessThanOrEqualTo($now)
            ) {
                return 'انتهت فترة السماح الخاصة بالترخيص المختار.';
            }
        } elseif (
            $license->license_model
                === License::MODEL_SUBSCRIPTION
            && (
                $license->expires_at === null
                || $license->expires_at->lessThanOrEqualTo($now)
            )
        ) {
            return 'انتهت صلاحية الاشتراك المختار.';
        }

        return null;
    }

    private function assertReusableInstallation(
        LicenseInstallation $installation,
        License $license,
        OfflineActivationRequest $activationRequest,
        string $deviceKeyId,
    ): void {
        if ($installation->license_id !== $license->id) {
            throw ValidationException::withMessages([
                'license_id' =>
                    'معرّف التثبيت مرتبط بترخيص آخر بالفعل.',
            ]);
        }

        if (
            $installation->status
            !== LicenseInstallation::STATUS_ACTIVE
        ) {
            throw ValidationException::withMessages([
                'license_id' =>
                    'التثبيت الموجود ليس نشطًا ولا يمكن إصدار ملف جديد له.',
            ]);
        }

        $metadata = $installation->metadata ?? [];
        $storedFingerprint = (string) (
            $metadata['device_fingerprint'] ?? ''
        );
        $storedDeviceKeyId = (string) (
            $metadata['device_key_id'] ?? ''
        );

        if (
            $storedFingerprint !== ''
            && ! hash_equals(
                $storedFingerprint,
                $activationRequest->device_fingerprint,
            )
        ) {
            throw ValidationException::withMessages([
                'license_id' =>
                    'بصمة الجهاز لا تطابق التثبيت المسجل.',
            ]);
        }

        if (
            $storedDeviceKeyId !== ''
            && ! hash_equals($storedDeviceKeyId, $deviceKeyId)
        ) {
            throw ValidationException::withMessages([
                'license_id' =>
                    'مفتاح الجهاز لا يطابق التثبيت المسجل.',
            ]);
        }
    }

    private function installationMetadata(
        OfflineActivationRequest $activationRequest,
        string $deviceKeyId,
    ): array {
        return [
            'offline_activation' => true,
            'deployment_mode' =>
                $activationRequest->deployment_mode,
            'device_fingerprint' =>
                $activationRequest->device_fingerprint,
            'device_key_id' => $deviceKeyId,
            'latest_activation_request_id' =>
                $activationRequest->request_id,
        ];
    }

    private function recordFailure(
        Request $request,
        string $eventType,
        string $message,
        ?string $requestId,
        array $context,
    ): void {
        LicenseEvent::query()->create([
            'actor_id' => $request->user()?->id,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => $requestId ?? (string) Str::uuid(),
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }
}
