@extends('layouts.vendor')

@section('title', 'التراخيص')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إدارة التراخيص</h1>
            <p>البحث في التراخيص ومراجعة حالتها والعملاء والمنتجات والخطط المرتبطة بها.</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.offline-activation-requests.index') }}">طلبات التفعيل</a>
            <a class="button button-primary" href="{{ route('vendor.licenses.create') }}">إضافة ترخيص</a>
        </div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" style="grid-template-columns: minmax(220px, 1fr) repeat(3, 180px) auto;" method="GET" action="{{ route('vendor.licenses.index') }}">
                <div>
                    <label for="q">البحث</label>
                    <input id="q" name="q" value="{{ $search }}" placeholder="معرّف الترخيص، العميل، المنتج أو الخطة">
                </div>
                <div>
                    <label for="status">الحالة</label>
                    <select id="status" name="status">
                        <option value="">كل الحالات</option>
                        @foreach ($statusLabels as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="license_model">النموذج</label>
                    <select id="license_model" name="license_model">
                        <option value="">كل النماذج</option>
                        @foreach ($modelLabels as $value => $label)
                            <option value="{{ $value }}" @selected($licenseModel === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="product_id">المنتج</label>
                    <select id="product_id" name="product_id">
                        <option value="">كل المنتجات</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->name_ar }} ({{ $product->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="actions">
                    <button class="button button-primary" type="submit">تطبيق</button>
                    <a class="button button-secondary" href="{{ route('vendor.licenses.index') }}">إعادة ضبط</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>الترخيص</th>
                        <th>العميل</th>
                        <th>المنتج والخطة</th>
                        <th>النموذج والحالة</th>
                        <th>السعة</th>
                        <th>الفترة</th>
                        <th>آخر تحديث</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($licenses as $license)
                    @php
                        $badgeClass = match ($license->status) {
                            'active' => 'badge-active',
                            'suspended' => 'badge-suspended',
                            'trial' => 'badge-trial',
                            'grace' => 'badge-grace',
                            'read_only' => 'badge-read-only',
                            default => 'badge-expired',
                        };
                    @endphp
                    <tr>
                        <td><strong class="code">{{ $license->license_id }}</strong><div class="muted">#{{ $license->id }}</div></td>
                        <td><strong>{{ $license->customer->name }}</strong><div class="muted">{{ $license->customer->customer_code }}</div></td>
                        <td><strong>{{ $license->product->name_ar }}</strong><div class="muted">{{ $license->plan->name_ar }} ({{ $license->plan->code }})</div></td>
                        <td><div>{{ $modelLabels[$license->license_model] ?? $license->license_model }}</div><span class="badge {{ $badgeClass }}" style="margin-top: 6px;">{{ $statusLabels[$license->status] ?? $license->status }}</span></td>
                        <td><strong>{{ $license->max_users ?? 'غير محدود' }}</strong><div class="muted">{{ $license->modules_count }} وحدة — {{ $license->installations_count }} تثبيت</div></td>
                        <td><div>{{ $license->starts_at->format('Y-m-d') }}</div><div class="muted">{{ $license->expires_at?->format('Y-m-d') ?? 'دائم' }}</div></td>
                        <td>{{ $license->updated_at->format('Y-m-d H:i') }}</td>
                        <td><div class="actions"><a class="button button-secondary" href="{{ route('vendor.licenses.show', $license) }}">عرض</a><a class="button button-secondary" href="{{ route('vendor.licenses.edit', $license) }}">تعديل</a></div></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">لا توجد تراخيص مطابقة.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($licenses->hasPages())
            <nav class="pagination" aria-label="صفحات التراخيص">
                @if ($licenses->onFirstPage())<span class="muted">السابق</span>@else<a class="button button-secondary" href="{{ $licenses->previousPageUrl() }}">السابق</a>@endif
                <span class="muted">صفحة {{ $licenses->currentPage() }} من {{ $licenses->lastPage() }}</span>
                @if ($licenses->hasMorePages())<a class="button button-secondary" href="{{ $licenses->nextPageUrl() }}">التالي</a>@else<span class="muted">التالي</span>@endif
            </nav>
        @endif
    </section>
@endsection
