@extends('layouts.vendor')

@section('title', 'تفاصيل الترخيص')

@section('content')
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

    <section class="page-heading"><div><h1>تفاصيل الترخيص</h1><p class="code">{{ $license->license_id }}</p></div><div class="actions"><a class="button button-secondary" href="{{ route('vendor.licenses.index') }}">كل التراخيص</a><a class="button button-primary" href="{{ route('vendor.licenses.edit', $license) }}">تعديل الترخيص</a></div></section>

    <section class="grid grid-4" style="margin-bottom: 20px;">
        <div class="card stat"><span>الحالة</span><strong><span class="badge {{ $badgeClass }}">{{ $statusLabels[$license->status] ?? $license->status }}</span></strong></div>
        <div class="card stat"><span>النموذج</span><strong>{{ $modelLabels[$license->license_model] ?? $license->license_model }}</strong></div>
        <div class="card stat"><span>المستخدمون</span><strong>{{ $license->max_users ?? 'غير محدود' }}</strong></div>
        <div class="card stat"><span>التثبيتات</span><strong>{{ $license->installations->count() }}</strong></div>
    </section>

    <section class="grid grid-2" style="align-items: start; margin-bottom: 20px;">
        <div class="card"><div class="card-body"><div class="section-heading"><h2>البيانات الأساسية</h2></div><dl class="details-list">
            <div><dt>العميل</dt><dd><a href="{{ route('vendor.customers.show', $license->customer) }}"><strong>{{ $license->customer->name }}</strong></a><br><span class="muted">{{ $license->customer->customer_code }}</span></dd></div>
            <div><dt>المنتج</dt><dd>{{ $license->product->name_ar }} ({{ $license->product->code }})</dd></div>
            <div><dt>الخطة</dt><dd>{{ $license->plan->name_ar }} ({{ $license->plan->code }})</dd></div>
            <div><dt>استحقاق الإصدار</dt><dd>{{ $license->version_entitlement ?: 'غير محدد' }}</dd></div>
            <div><dt>تاريخ البداية</dt><dd>{{ $license->starts_at->format('Y-m-d H:i') }}</dd></div>
            <div><dt>تاريخ الانتهاء</dt><dd>{{ $license->expires_at?->format('Y-m-d H:i') ?? 'دائم' }}</dd></div>
            <div><dt>نهاية فترة السماح</dt><dd>{{ $license->grace_ends_at?->format('Y-m-d H:i') ?? 'غير محدد' }}</dd></div>
            <div><dt>انتهاء الصيانة</dt><dd>{{ $license->maintenance_expires_at?->format('Y-m-d H:i') ?? 'غير محدد' }}</dd></div>
            <div><dt>آخر إصدار</dt><dd>{{ $license->last_issued_at?->format('Y-m-d H:i') ?? 'لم يصدر بعد' }}</dd></div>
            <div><dt>آخر تحديث</dt><dd>{{ $license->updated_at->format('Y-m-d H:i') }}</dd></div>
        </dl></div></div>
        <div class="card"><div class="card-body"><div class="section-heading"><h2>الوحدات المفعّلة</h2><span class="muted">{{ $license->modules->count() }} وحدة</span></div><div class="checkbox-grid">@forelse ($license->modules as $module)<div class="checkbox-item"><span><strong>{{ $module->name_ar }}</strong><small>{{ $module->code }}</small></span></div>@empty<div class="empty">لا توجد وحدات مفعّلة.</div>@endforelse</div></div></div>
    </section>

    <section class="card" style="margin-bottom: 20px;"><div class="card-body"><div class="section-heading"><h2>التثبيتات</h2><div class="actions"><span class="muted">{{ $license->installations->count() }} تثبيت</span><a class="button button-primary" href="{{ route('vendor.licenses.installations.create', $license) }}">تسجيل تثبيت</a></div></div></div><div class="table-wrap"><table><thead><tr><th>معرّف التثبيت</th><th>الجهاز</th><th>الحالة</th><th>الإصدار</th><th>آخر ظهور</th><th>آخر IP</th></tr></thead><tbody>@forelse ($license->installations as $installation)<tr><td><a class="code" href="{{ route('vendor.installations.show', $installation) }}">{{ $installation->installation_id }}</a></td><td>{{ $installation->machine_name ?: 'غير معروف' }}</td><td>{{ $installation->status }}</td><td>{{ $installation->application_version ?: 'غير معروف' }}</td><td>{{ $installation->last_seen_at?->format('Y-m-d H:i') ?? 'لا يوجد' }}</td><td>{{ $installation->last_ip_address ?: 'لا يوجد' }}</td></tr>@empty<tr><td colspan="6" class="empty">لم يتم تسجيل أي تثبيت حتى الآن.</td></tr>@endforelse</tbody></table></div></section>

    <section class="card"><div class="card-body"><div class="section-heading"><h2>سجل الأحداث</h2><span class="muted">آخر 30 حدثًا</span></div><div class="timeline">@forelse ($license->events as $event)<article class="timeline-item"><strong>{{ $event->message ?: $event->event_type }}</strong><div class="muted">{{ $event->occurred_at->format('Y-m-d H:i') }} — {{ $event->actor?->name ?? 'النظام' }} — {{ $event->event_type }}</div></article>@empty<div class="empty">لا توجد أحداث مسجلة.</div>@endforelse</div></div></section>
@endsection
