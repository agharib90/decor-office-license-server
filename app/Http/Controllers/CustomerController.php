<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\LicenseEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');

        $customers = Customer::query()
            ->withCount('licenses')
            ->addSelect([
                'last_activity_at' => LicenseEvent::query()
                    ->select('occurred_at')
                    ->whereColumn('customer_id', 'customers.id')
                    ->latest('occurred_at')
                    ->limit(1),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('customer_code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($status, [Customer::STATUS_ACTIVE, Customer::STATUS_SUSPENDED], true),
                fn ($query) => $query->where('status', $status),
            )
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('vendor.customers.index', compact('customers', 'search', 'status'));
    }

    public function create(): View
    {
        return view('vendor.customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = DB::transaction(function () use ($request): Customer {
            $customer = Customer::query()->create($request->validated());

            $this->recordEvent(
                customer: $customer,
                request: $request,
                eventType: 'customer.created',
                message: 'تم إنشاء العميل من بوابة البائع.',
                context: ['status' => $customer->status],
            );

            return $customer;
        });

        return redirect()
            ->route('vendor.customers.show', $customer)
            ->with('success', 'تم إنشاء العميل بنجاح.');
    }

    public function show(Customer $customer): View
    {
        $customer->loadCount('licenses');
        $customer->load([
            'licenses' => fn ($query) => $query->with(['product', 'plan'])->latest()->limit(10),
            'events' => fn ($query) => $query->with('actor')->latest('occurred_at')->limit(20),
        ]);

        return view('vendor.customers.show', compact('customer'));
    }

    public function edit(Customer $customer): View
    {
        return view('vendor.customers.edit', compact('customer'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        DB::transaction(function () use ($request, $customer): void {
            $trackedFields = [
                'customer_code', 'name', 'contact_name', 'email', 'phone',
                'alternate_phone', 'tax_number', 'address', 'notes', 'status',
            ];

            $before = $customer->only($trackedFields);
            $oldStatus = $customer->status;
            $customer->update($request->validated());
            $customer->refresh();

            $eventType = match (true) {
                $oldStatus !== Customer::STATUS_SUSPENDED
                    && $customer->status === Customer::STATUS_SUSPENDED => 'customer.suspended',
                $oldStatus === Customer::STATUS_SUSPENDED
                    && $customer->status === Customer::STATUS_ACTIVE => 'customer.reactivated',
                default => 'customer.updated',
            };

            $this->recordEvent(
                customer: $customer,
                request: $request,
                eventType: $eventType,
                message: match ($eventType) {
                    'customer.suspended' => 'تم تعليق العميل من بوابة البائع.',
                    'customer.reactivated' => 'تمت إعادة تنشيط العميل من بوابة البائع.',
                    default => 'تم تحديث بيانات العميل من بوابة البائع.',
                },
                context: [
                    'before' => $before,
                    'after' => $customer->only($trackedFields),
                ],
            );
        });

        return redirect()
            ->route('vendor.customers.show', $customer)
            ->with('success', 'تم تحديث بيانات العميل بنجاح.');
    }

    private function recordEvent(
        Customer $customer,
        Request $request,
        string $eventType,
        string $message,
        array $context = [],
    ): void {
        $customer->events()->create([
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
