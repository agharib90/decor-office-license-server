<?php

namespace App\Http\Controllers;

use App\Exceptions\OfflineActivationException;
use App\Http\Requests\ImportOfflineActivationRequest;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\OfflineActivationRequest;
use App\Models\Product;
use App\Services\Licensing\OfflineActivationCipher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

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
        ]);

        return view('vendor.offline-activation-requests.show', [
            'activationRequest' => $offlineActivationRequest,
            'statusLabels' => self::STATUS_LABELS,
            'deploymentLabels' => self::DEPLOYMENT_LABELS,
            'deviceKeyId' => $cipher->recipientKeyIdFromBase64(
                $offlineActivationRequest->device_public_key,
            ),
        ]);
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
