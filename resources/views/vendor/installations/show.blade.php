@extends('layouts.vendor')

@section('title', 'تفاصيل التثبيت')

@section('content')
<section class="page-heading">
    <div>
        <h1>{{ $installation->machine_name ?: 'تثبيت غير مسمى' }}</h1>
        <p class="code">{{ $installation->installation_id }}</p>
    </div>
    <div class="actions">
        <a class="button button-secondary" href="{{ route('vendor.licenses.show', $installation->license) }}">العودة إلى الترخيص</a>

        @if ($installation->status === \App\Models\LicenseInstallation::STATUS_ACTIVE)
            <form method="POST" action="{{ route('vendor.installations.disable', $installation) }}">@csrf @method('PATCH')
                <button class="button button-secondary" type="submit">تعطيل</button>
            </form>
        @endif

        @if ($installation->status === \App\Models\LicenseInstallation::STATUS_DISABLED)
            <form method="POST" action="{{ route('vendor.installations.reactivate', $installation) }}">@csrf @method('PATCH')
                <button class="button button-primary" type="submit">إعادة تنشيط</button>
            </form>
        @endif

        @if (in_array($installation->status, [
            \App\Models\LicenseInstallation::STATUS_ACTIVE,
            \App\Models\LicenseInstallation::STATUS_DISABLED,
        ], true))
            <form method="POST" action="{{ route('vendor.installations.revoke', $installation) }}" onsubmit="return confirm('الإلغاء نهائي. هل أنت متأكد؟')">@csrf @method('PATCH')
                <button class="button button-secondary" type="submit">إلغاء التثبيت</button>
            </form>
        @endif
    </div>
</section>

<section class="grid grid-4" style="margin-bottom:20px">
    <div class="card stat"><span>الحالة</span><strong>{{ $statusLabels[$installation->status] ?? $installation->status }}</strong></div>
    <div class="card stat"><span>الإصدار</span><strong>{{ $installation->application_version ?: 'غير معروف' }}</strong></div>
    <div class="card stat"><span>آخر اتصال</span><strong>{{ $installation->last_seen_at?->format('Y-m-d H:i') ?? 'لا يوجد' }}</strong></div>
    <div class="card stat"><span>آخر IP</span><strong class="code">{{ $installation->last_ip_address ?: 'لا يوجد' }}</strong></div>
</section>

@if ($errors->has('installation'))
    <div class="notice" style="margin-bottom:20px">{{ $errors->first('installation') }}</div>
@endif

<section class="card" style="margin-bottom:20px"><div class="card-body">
    <div class="section-heading"><h2>بيانات التثبيت</h2></div>
    <dl class="details-list">
        <div><dt>العميل</dt><dd>{{ $installation->license->customer->name }}</dd></div>
        <div><dt>المنتج</dt><dd>{{ $installation->license->product->name_ar }}</dd></div>
        <div><dt>معرّف الترخيص</dt><dd class="code">{{ $installation->license->license_id }}</dd></div>
        <div><dt>معرّف التثبيت</dt><dd class="code">{{ $installation->installation_id }}</dd></div>
        <div><dt>اسم الجهاز</dt><dd>{{ $installation->machine_name ?: 'غير معروف' }}</dd></div>
        <div><dt>تاريخ التفعيل</dt><dd>{{ $installation->activated_at?->format('Y-m-d H:i') ?? 'غير محدد' }}</dd></div>
        <div><dt>أول اتصال</dt><dd>{{ $installation->first_seen_at?->format('Y-m-d H:i') ?? 'لا يوجد' }}</dd></div>
        <div><dt>تاريخ الإلغاء</dt><dd>{{ $installation->revoked_at?->format('Y-m-d H:i') ?? 'لا يوجد' }}</dd></div>
    </dl>
</div></section>

<section class="card"><div class="card-body">
    <div class="section-heading"><h2>سجل التثبيت</h2><span class="muted">آخر 30 حدثًا</span></div>
    <div class="timeline">
        @forelse ($installation->events as $event)
            <article class="timeline-item">
                <strong>{{ $event->message ?: $event->event_type }}</strong>
                <div class="muted">{{ $event->occurred_at->format('Y-m-d H:i') }} — {{ $event->actor?->name ?? 'النظام' }} — {{ $event->event_type }}</div>
            </article>
        @empty
            <div class="empty">لا توجد أحداث مسجلة.</div>
        @endforelse
    </div>
</div></section>
@endsection
