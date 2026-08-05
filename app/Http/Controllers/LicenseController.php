<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveLicenseRequest;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LicenseController extends Controller
{
    private const STATUS_LABELS = [
        License::STATUS_TRIAL => 'تجريبي',
        License::STATUS_ACTIVE => 'نشط',
        License::STATUS_GRACE => 'فترة سماح',
        License::STATUS_READ_ONLY => 'قراءة فقط',
        License::STATUS_SUSPENDED => 'معلّق',
        License::STATUS_EXPIRED => 'منتهي',
    ];

    private const MODEL_LABELS = [
        License::MODEL_SUBSCRIPTION => 'اشتراك',
        License::MODEL_PERPETUAL => 'دائم',
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $licenseModel = (string) $request->query('license_model');
        $productId = $request->integer('product_id');

        $licenses = License::query()
            ->with([
                'customer:id,customer_code,name',
                'product:id,code,name_ar',
                'plan:id,code,name_ar',
            ])
            ->withCount(['modules', 'installations'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('license_id', 'like', "%{$search}%")
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query
                                ->where('customer_code', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('product', function (Builder $query) use ($search): void {
                            $query
                                ->where('code', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%")
                                ->orWhere('name_en', 'like', "%{$search}%");
                        })
                        ->orWhereHas('plan', function (Builder $query) use ($search): void {
                            $query
                                ->where('code', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%")
                                ->orWhere('name_en', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                array_key_exists($status, self::STATUS_LABELS),
                fn (Builder $query) => $query->where('status', $status),
            )
            ->when(
                array_key_exists($licenseModel, self::MODEL_LABELS),
                fn (Builder $query) => $query->where('license_model', $licenseModel),
            )
            ->when(
                $productId > 0,
                fn (Builder $query) => $query->where('product_id', $productId),
            )
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name_ar')
            ->get(['id', 'code', 'name_ar']);

        return view('vendor.licenses.index', [
            'licenses' => $licenses,
            'products' => $products,
            'search' => $search,
            'status' => $status,
            'licenseModel' => $licenseModel,
            'productId' => $productId,
            'statusLabels' => self::STATUS_LABELS,
            'modelLabels' => self::MODEL_LABELS,
        ]);
    }

    public function create(): View
    {
        return view('vendor.licenses.create', array_merge(
            $this->formOptions(),
            [
                'license' => null,
                'statusLabels' => self::STATUS_LABELS,
                'modelLabels' => self::MODEL_LABELS,
            ],
        ));
    }

    public function store(SaveLicenseRequest $request): RedirectResponse
    {
        $license = DB::transaction(function () use ($request): License {
            $data = $request->validated();
            $moduleIds = $data['module_ids'] ?? [];
            unset($data['module_ids']);

            $data['license_id'] = (string) Str::uuid();
            $data = $this->normalizeLicenseData($data);

            $license = License::query()->create($data);
            $license->modules()->sync($moduleIds);
            $license->load('modules:id');

            $this->recordEvent(
                license: $license,
                request: $request,
                eventType: 'license.created',
                message: 'تم إنشاء الترخيص من بوابة البائع.',
                context: [
                    'license' => $this->snapshot($license),
                    'module_ids' => $license->modules->pluck('id')->sort()->values()->all(),
                ],
            );

            return $license;
        });

        return redirect()
            ->route('vendor.licenses.show', $license)
            ->with('success', 'تم إنشاء الترخيص بنجاح.');
    }

    public function show(License $license): View
    {
        $license->load([
            'customer',
            'product',
            'plan',
            'modules' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'installations' => fn ($query) => $query->latest('last_seen_at')->latest('id'),
            'offlineIssuances' => fn ($query) => $query
                ->with(['installation', 'issuedBy'])
                ->orderByDesc('revision'),
            'events' => fn ($query) => $query
                ->with('actor')
                ->latest('occurred_at')
                ->limit(30),
        ]);

        return view('vendor.licenses.show', [
            'license' => $license,
            'statusLabels' => self::STATUS_LABELS,
            'modelLabels' => self::MODEL_LABELS,
        ]);
    }

    public function edit(License $license): View
    {
        $license->load('modules');

        return view('vendor.licenses.edit', array_merge(
            $this->formOptions($license),
            [
                'license' => $license,
                'statusLabels' => self::STATUS_LABELS,
                'modelLabels' => self::MODEL_LABELS,
            ],
        ));
    }

    public function update(SaveLicenseRequest $request, License $license): RedirectResponse
    {
        DB::transaction(function () use ($request, $license): void {
            $license->load('modules:id');

            $before = $this->snapshot($license);
            $beforeModuleIds = $license->modules->pluck('id')->sort()->values()->all();
            $oldStatus = $license->status;

            $data = $request->validated();
            $moduleIds = $data['module_ids'] ?? [];
            unset($data['module_ids']);

            $license->update($this->normalizeLicenseData($data));
            $license->modules()->sync($moduleIds);
            $license->refresh()->load('modules:id');

            $eventType = match (true) {
                $oldStatus !== License::STATUS_SUSPENDED
                    && $license->status === License::STATUS_SUSPENDED => 'license.suspended',
                $oldStatus === License::STATUS_SUSPENDED
                    && $license->status === License::STATUS_ACTIVE => 'license.reactivated',
                $oldStatus !== $license->status => 'license.status_changed',
                default => 'license.updated',
            };

            $this->recordEvent(
                license: $license,
                request: $request,
                eventType: $eventType,
                message: match ($eventType) {
                    'license.suspended' => 'تم تعليق الترخيص من بوابة البائع.',
                    'license.reactivated' => 'تمت إعادة تنشيط الترخيص من بوابة البائع.',
                    'license.status_changed' => 'تم تغيير حالة الترخيص من بوابة البائع.',
                    default => 'تم تحديث بيانات الترخيص من بوابة البائع.',
                },
                context: [
                    'before' => $before,
                    'after' => $this->snapshot($license),
                    'before_module_ids' => $beforeModuleIds,
                    'after_module_ids' => $license->modules->pluck('id')->sort()->values()->all(),
                ],
            );
        });

        return redirect()
            ->route('vendor.licenses.show', $license)
            ->with('success', 'تم تحديث الترخيص بنجاح.');
    }

    private function formOptions(?License $license = null): array
    {
        $currentModuleIds = $license?->modules->pluck('id')->all() ?? [];

        $customers = Customer::query()
            ->where(function (Builder $query) use ($license): void {
                $query->where('status', Customer::STATUS_ACTIVE);

                if ($license !== null) {
                    $query->orWhere('id', $license->customer_id);
                }
            })
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'status']);

        $products = Product::query()
            ->where(function (Builder $query) use ($license): void {
                $query->where('is_active', true);

                if ($license !== null) {
                    $query->orWhere('id', $license->product_id);
                }
            })
            ->orderBy('name_ar')
            ->get(['id', 'code', 'name_ar', 'is_active']);

        $plans = Plan::query()
            ->with('modules:id')
            ->where(function (Builder $query) use ($license): void {
                $query->where('is_active', true);

                if ($license !== null) {
                    $query->orWhere('id', $license->plan_id);
                }
            })
            ->orderBy('name_ar')
            ->get([
                'id',
                'product_id',
                'code',
                'name_ar',
                'default_max_users',
                'is_active',
            ]);

        $modules = Module::query()
            ->where(function (Builder $query) use ($currentModuleIds): void {
                $query->where('is_active', true);

                if ($currentModuleIds !== []) {
                    $query->orWhereIn('id', $currentModuleIds);
                }
            })
            ->orderBy('product_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'product_id',
                'code',
                'name_ar',
                'is_active',
            ]);

        return compact('customers', 'products', 'plans', 'modules');
    }

    private function normalizeLicenseData(array $data): array
    {
        if ($data['license_model'] === License::MODEL_PERPETUAL) {
            $data['expires_at'] = null;
        }

        if ($data['status'] !== License::STATUS_GRACE) {
            $data['grace_ends_at'] = null;
        }

        return $data;
    }

    private function snapshot(License $license): array
    {
        return [
            'customer_id' => $license->customer_id,
            'product_id' => $license->product_id,
            'plan_id' => $license->plan_id,
            'license_model' => $license->license_model,
            'status' => $license->status,
            'max_users' => $license->max_users,
            'starts_at' => $license->starts_at?->toIso8601String(),
            'expires_at' => $license->expires_at?->toIso8601String(),
            'grace_ends_at' => $license->grace_ends_at?->toIso8601String(),
            'maintenance_expires_at' => $license->maintenance_expires_at?->toIso8601String(),
            'version_entitlement' => $license->version_entitlement,
        ];
    }

    private function recordEvent(
        License $license,
        Request $request,
        string $eventType,
        string $message,
        array $context = [],
    ): void {
        $license->events()->create([
            'customer_id' => $license->customer_id,
            'actor_id' => $request->user()?->id,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => (string) Str::uuid(),
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }
}
