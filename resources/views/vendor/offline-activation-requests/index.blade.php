@extends('layouts.vendor')

@section('title', 'طلبات التفعيل اليدوي')

@section('content')
    <section class="page-heading">
        <div>
            <h1>طلبات التفعيل اليدوي</h1>
            <p>استيراد ومراجعة ملفات طلبات التفعيل المشفّرة قبل ربطها بالتراخيص وإصدار ملفات الرخصة.</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.licenses.index') }}">التراخيص</a>
            <a class="button button-primary" href="{{ route('vendor.offline-activation-requests.create') }}">استيراد طلب تفعيل</a>
        </div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" style="grid-template-columns: minmax(220px, 1fr) 190px 220px auto;" method="GET" action="{{ route('vendor.offline-activation-requests.index') }}">
                <div>
                    <label for="q">البحث</label>
                    <input id="q" name="q" value="{{ $search }}" placeholder="معرّف الطلب أو التثبيت أو اسم الجهاز">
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
                    <label for="product_id">المنتج</label>
                    <select id="product_id" name="product_id">
                        <option value="">كل المنتجات</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->name_ar }} ({{ $product->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="actions" style="align-self: end;">
                    <button class="button button-primary" type="submit">تصفية</button>
                    <a class="button button-secondary" href="{{ route('vendor.offline-activation-requests.index') }}">إعادة ضبط</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>طلب التفعيل</th>
                        <th>المنتج</th>
                        <th>الجهاز</th>
                        <th>نوع التشغيل</th>
                        <th>الحالة</th>
                        <th>الرخصة المرتبطة</th>
                        <th>تاريخ الطلب</th>
                        <th>تاريخ الاستيراد</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($activationRequests as $activationRequest)
                        <tr>
                            <td>
                                <a class="code" href="{{ route('vendor.offline-activation-requests.show', $activationRequest) }}">{{ $activationRequest->request_id }}</a>
                                <div class="muted code">{{ $activationRequest->installation_id }}</div>
                            </td>
                            <td>{{ $activationRequest->product->name_ar }}<div class="muted">{{ $activationRequest->product->code }}</div></td>
                            <td>{{ $activationRequest->machine_name ?: 'غير معروف' }}<div class="muted">{{ $activationRequest->application_version ?: 'إصدار غير معروف' }}</div></td>
                            <td>{{ $deploymentLabels[$activationRequest->deployment_mode] ?? $activationRequest->deployment_mode }}</td>
                            <td>{{ $statusLabels[$activationRequest->status] ?? $activationRequest->status }}</td>
                            <td>
                                @if ($activationRequest->license)
                                    <a class="code" href="{{ route('vendor.licenses.show', $activationRequest->license) }}">{{ $activationRequest->license->license_id }}</a>
                                    <div class="muted">{{ $activationRequest->license->customer?->name }}</div>
                                @else
                                    <span class="muted">لم يتم الربط</span>
                                @endif
                            </td>
                            <td>{{ $activationRequest->generated_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $activationRequest->imported_at->format('Y-m-d H:i') }}<div class="muted">{{ $activationRequest->importedBy?->name ?? 'النظام' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">لا توجد طلبات تفعيل مستوردة حتى الآن.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($activationRequests->hasPages())
            <div class="card-body">{{ $activationRequests->links() }}</div>
        @endif
    </section>
@endsection
