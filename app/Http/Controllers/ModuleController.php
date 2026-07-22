<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveModuleRequest;
use App\Models\LicenseEvent;
use App\Models\Module;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ModuleController extends Controller
{
    public function index(Product $product, Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');

        $modules = $product->modules()
            ->withCount(['dependencies', 'dependents', 'plans', 'licenses'])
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
                fn (Builder $query) => $query->where('is_active', $status === 'active'),
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('vendor.catalog.modules.index', compact(
            'product',
            'modules',
            'search',
            'status',
        ));
    }

    public function create(Product $product): View
    {
        $dependencyOptions = $product->modules()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('vendor.catalog.modules.create', compact(
            'product',
            'dependencyOptions',
        ));
    }

    public function store(
        SaveModuleRequest $request,
        Product $product,
    ): RedirectResponse {
        $module = DB::transaction(function () use ($request, $product): Module {
            $data = $request->validated();
            $dependencyIds = $data['dependency_ids'] ?? [];
            unset($data['dependency_ids']);

            $module = $product->modules()->create($data);
            $module->dependencies()->sync($dependencyIds);

            $this->recordEvent(
                module: $module,
                request: $request,
                eventType: 'module.created',
                message: 'تم إنشاء الوحدة من بوابة البائع.',
                context: ['after' => $this->snapshot($module)],
            );

            return $module;
        });

        return redirect()
            ->route('vendor.catalog.modules.show', $module)
            ->with('success', 'تم إنشاء الوحدة بنجاح.');
    }

    public function show(Module $module): View
    {
        $module->load([
            'product',
            'dependencies' => fn ($query) => $query
                ->orderBy('sort_order')
                ->orderBy('id'),
            'dependents' => fn ($query) => $query
                ->orderBy('sort_order')
                ->orderBy('id'),
            'plans' => fn ($query) => $query->orderBy('id'),
        ]);

        $module->loadCount(['dependencies', 'dependents', 'plans', 'licenses']);

        $events = LicenseEvent::query()
            ->with('actor')
            ->where('event_type', 'like', 'module.%')
            ->where('context->module_id', $module->id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        return view('vendor.catalog.modules.show', compact('module', 'events'));
    }

    public function edit(Module $module): View
    {
        $module->load('product');

        $dependencyOptions = $module->product->modules()
            ->whereKeyNot($module->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $selectedDependencyIds = $module->dependencies()
            ->pluck('modules.id')
            ->all();

        return view('vendor.catalog.modules.edit', compact(
            'module',
            'dependencyOptions',
            'selectedDependencyIds',
        ));
    }

    public function update(
        SaveModuleRequest $request,
        Module $module,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $module): void {
            $before = $this->snapshot($module);

            $data = $request->validated();
            $dependencyIds = $data['dependency_ids'] ?? [];
            unset($data['dependency_ids']);

            $module->update($data);
            $module->dependencies()->sync($dependencyIds);
            $module->refresh();

            $eventType = match (true) {
                $before['is_active'] && ! $module->is_active => 'module.deactivated',
                ! $before['is_active'] && $module->is_active => 'module.reactivated',
                default => 'module.updated',
            };

            $this->recordEvent(
                module: $module,
                request: $request,
                eventType: $eventType,
                message: match ($eventType) {
                    'module.deactivated' => 'تم تعطيل الوحدة من بوابة البائع.',
                    'module.reactivated' => 'تمت إعادة تنشيط الوحدة من بوابة البائع.',
                    default => 'تم تحديث بيانات الوحدة من بوابة البائع.',
                },
                context: [
                    'before' => $before,
                    'after' => $this->snapshot($module),
                ],
            );
        });

        return redirect()
            ->route('vendor.catalog.modules.show', $module)
            ->with('success', 'تم تحديث الوحدة بنجاح.');
    }

    private function snapshot(Module $module): array
    {
        return [
            'product_id' => $module->product_id,
            'code' => $module->code,
            'name_ar' => $module->name_ar,
            'name_en' => $module->name_en,
            'sort_order' => $module->sort_order,
            'is_active' => $module->is_active,
            'dependency_ids' => $module->dependencies()
                ->orderBy('modules.id')
                ->pluck('modules.id')
                ->all(),
        ];
    }

    private function recordEvent(
        Module $module,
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
                'product_id' => $module->product_id,
                'module_id' => $module->id,
            ], $context),
            'occurred_at' => now(),
        ]);
    }
}
