<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductRequest;
use App\Models\LicenseEvent;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');

        $products = Product::query()
            ->withCount(['modules', 'plans', 'licenses'])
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
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('vendor.catalog.products.index', compact(
            'products',
            'search',
            'status',
        ));
    }

    public function create(): View
    {
        return view('vendor.catalog.products.create');
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            $product = Product::query()->create($request->validated());

            $this->recordEvent(
                product: $product,
                request: $request,
                eventType: 'product.created',
                message: 'تم إنشاء المنتج من بوابة البائع.',
                context: [
                    'after' => $this->snapshot($product),
                ],
            );

            return $product;
        });

        return redirect()
            ->route('vendor.catalog.products.show', $product)
            ->with('success', 'تم إنشاء المنتج بنجاح.');
    }

    public function show(Product $product): View
    {
        $product->loadCount(['modules', 'plans', 'licenses']);
        $product->load([
            'modules' => fn ($query) => $query
                ->withCount(['plans', 'licenses'])
                ->orderBy('sort_order')
                ->orderBy('id'),
            'plans' => fn ($query) => $query
                ->withCount(['modules', 'licenses'])
                ->orderBy('id'),
        ]);

        $events = LicenseEvent::query()
            ->with('actor')
            ->where('event_type', 'like', 'product.%')
            ->where('context->product_id', $product->id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        return view('vendor.catalog.products.show', compact(
            'product',
            'events',
        ));
    }

    public function edit(Product $product): View
    {
        return view('vendor.catalog.products.edit', compact('product'));
    }

    public function update(
        SaveProductRequest $request,
        Product $product,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $product): void {
            $before = $this->snapshot($product);

            $product->update($request->validated());
            $product->refresh();

            $eventType = match (true) {
                $before['is_active'] && ! $product->is_active => 'product.deactivated',
                ! $before['is_active'] && $product->is_active => 'product.reactivated',
                default => 'product.updated',
            };

            $this->recordEvent(
                product: $product,
                request: $request,
                eventType: $eventType,
                message: match ($eventType) {
                    'product.deactivated' => 'تم تعطيل المنتج من بوابة البائع.',
                    'product.reactivated' => 'تمت إعادة تنشيط المنتج من بوابة البائع.',
                    default => 'تم تحديث بيانات المنتج من بوابة البائع.',
                },
                context: [
                    'before' => $before,
                    'after' => $this->snapshot($product),
                ],
            );
        });

        return redirect()
            ->route('vendor.catalog.products.show', $product)
            ->with('success', 'تم تحديث المنتج بنجاح.');
    }

    private function snapshot(Product $product): array
    {
        return [
            'code' => $product->code,
            'name_ar' => $product->name_ar,
            'name_en' => $product->name_en,
            'is_active' => $product->is_active,
        ];
    }

    private function recordEvent(
        Product $product,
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
            'context' => array_merge(
                ['product_id' => $product->id],
                $context,
            ),
            'occurred_at' => now(),
        ]);
    }
}
