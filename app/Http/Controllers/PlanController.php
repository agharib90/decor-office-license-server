<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePlanRequest;
use App\Models\LicenseEvent;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(Product $product, Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $type = (string) $request->query('type');

        $plans = $product->plans()
            ->withCount(['modules', 'licenses'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('code', 'like', "%{$search}%")
                        ->orWhere('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($status, ['active', 'inactive'], true),
                fn (Builder $query) => $query->where(
                    'is_active',
                    $status === 'active',
                ),
            )
            ->when(
                in_array($type, ['fixed', 'custom'], true),
                fn (Builder $query) => $query->where(
                    'is_custom',
                    $type === 'custom',
                ),
            )
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('vendor.catalog.plans.index', compact(
            'product',
            'plans',
            'search',
            'status',
            'type',
        ));
    }

    public function create(Product $product): View
    {
        $moduleOptions = $product->modules()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('vendor.catalog.plans.create', compact(
            'product',
            'moduleOptions',
        ));
    }

    public function store(
        SavePlanRequest $request,
        Product $product,
    ): RedirectResponse {
        $plan = DB::transaction(function () use ($request, $product): Plan {
            $data = $request->validated();
            $moduleIds = $data['module_ids'] ?? [];
            unset($data['module_ids']);

            $plan = $product->plans()->create($data);
            $plan->modules()->sync($moduleIds);

            $this->recordEvent(
                plan: $plan,
                request: $request,
                eventType: 'plan.created',
                message: 'تم إنشاء الخطة من بوابة البائع.',
                context: ['after' => $this->snapshot($plan)],
            );

            return $plan;
        });

        return redirect()
            ->route('vendor.catalog.plans.show', $plan)
            ->with('success', 'تم إنشاء الخطة بنجاح.');
    }

    public function show(Plan $plan): View
    {
        $plan->load([
            'product',
            'modules' => fn ($query) => $query
                ->orderBy('sort_order')
                ->orderBy('id'),
        ]);

        $plan->loadCount(['modules', 'licenses']);

        $events = LicenseEvent::query()
            ->with('actor')
            ->where('event_type', 'like', 'plan.%')
            ->where('context->plan_id', $plan->id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        return view('vendor.catalog.plans.show', compact('plan', 'events'));
    }

    public function edit(Plan $plan): View
    {
        $plan->load('product');

        $moduleOptions = $plan->product->modules()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $selectedModuleIds = $plan->modules()
            ->pluck('modules.id')
            ->all();

        return view('vendor.catalog.plans.edit', compact(
            'plan',
            'moduleOptions',
            'selectedModuleIds',
        ));
    }

    public function update(
        SavePlanRequest $request,
        Plan $plan,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $plan): void {
            $before = $this->snapshot($plan);

            $data = $request->validated();
            $moduleIds = $data['module_ids'] ?? [];
            unset($data['module_ids']);

            $plan->update($data);
            $plan->modules()->sync($moduleIds);
            $plan->refresh();

            $eventType = match (true) {
                $before['is_active'] && ! $plan->is_active => 'plan.deactivated',
                ! $before['is_active'] && $plan->is_active => 'plan.reactivated',
                default => 'plan.updated',
            };

            $this->recordEvent(
                plan: $plan,
                request: $request,
                eventType: $eventType,
                message: match ($eventType) {
                    'plan.deactivated' => 'تم تعطيل الخطة من بوابة البائع.',
                    'plan.reactivated' => 'تمت إعادة تنشيط الخطة من بوابة البائع.',
                    default => 'تم تحديث بيانات الخطة من بوابة البائع.',
                },
                context: [
                    'before' => $before,
                    'after' => $this->snapshot($plan),
                ],
            );
        });

        return redirect()
            ->route('vendor.catalog.plans.show', $plan)
            ->with('success', 'تم تحديث الخطة بنجاح.');
    }

    private function snapshot(Plan $plan): array
    {
        return [
            'product_id' => $plan->product_id,
            'code' => $plan->code,
            'name_ar' => $plan->name_ar,
            'name_en' => $plan->name_en,
            'default_max_users' => $plan->default_max_users,
            'is_custom' => $plan->is_custom,
            'is_active' => $plan->is_active,
            'module_ids' => $plan->modules()
                ->orderBy('modules.id')
                ->pluck('modules.id')
                ->all(),
        ];
    }

    private function recordEvent(
        Plan $plan,
        Request $request,
        string $eventType,
        string $message,
        array $context = [],
    ): void {
        LicenseEvent::query()->create([
            'actor_id' => $request->user()?->id,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => (string) Str::uuid(),
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => array_merge([
                'product_id' => $plan->product_id,
                'plan_id' => $plan->id,
            ], $context),
            'occurred_at' => now(),
        ]);
    }
}
