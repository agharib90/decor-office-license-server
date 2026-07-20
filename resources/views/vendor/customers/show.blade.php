@extends('layouts.vendor')
@section('title', $customer->name)
@section('content')
    <section class="page-heading">
        <div><h1>{{ $customer->name }}</h1><p>{{ $customer->customer_code }} — <span @class(['badge', 'badge-active' => $customer->status === 'active', 'badge-suspended' => $customer->status === 'suspended'])>{{ $customer->status === 'active' ? 'نشط' : 'معلق' }}</span></p></div>
        <a class="button button-primary" href="{{ route('vendor.customers.edit', $customer) }}">تعديل العميل</a>
    </section>
    <section class="grid grid-3" style="margin-bottom: 20px;">
        <article class="card stat"><span>عدد الرخص</span><strong>{{ $customer->licenses_count }}</strong></article>
        <article class="card stat"><span>تاريخ الإنشاء</span><strong style="font-size: 18px;">{{ $customer->created_at->format('Y-m-d H:i') }}</strong></article>
        <article class="card stat"><span>آخر تحديث</span><strong style="font-size: 18px;">{{ $customer->updated_at->format('Y-m-d H:i') }}</strong></article>
    </section>
    <section class="grid grid-2" style="align-items: start;">
        <article class="card"><div class="card-body"><div class="section-heading"><h2>بيانات العميل</h2></div><dl class="details-list">
            <div><dt>مسؤول التواصل</dt><dd>{{ $customer->contact_name ?: 'غير مسجل' }}</dd></div>
            <div><dt>البريد الإلكتروني</dt><dd>{{ $customer->email ?: 'غير مسجل' }}</dd></div>
            <div><dt>الهاتف</dt><dd>{{ $customer->phone ?: 'غير مسجل' }}</dd></div>
            <div><dt>الهاتف البديل</dt><dd>{{ $customer->alternate_phone ?: 'غير مسجل' }}</dd></div>
            <div><dt>الرقم الضريبي</dt><dd>{{ $customer->tax_number ?: 'غير مسجل' }}</dd></div>
            <div><dt>العنوان</dt><dd>{{ $customer->address ?: 'غير مسجل' }}</dd></div>
            <div style="grid-column: 1 / -1;"><dt>الملاحظات</dt><dd>{{ $customer->notes ?: 'لا توجد ملاحظات' }}</dd></div>
        </dl></div></article>
        <article class="card"><div class="card-body"><div class="section-heading"><h2>آخر الأنشطة</h2></div><div class="timeline">
            @forelse ($customer->events as $event)
                <div class="timeline-item"><strong>{{ $event->message ?: $event->event_type }}</strong><div class="muted">{{ $event->occurred_at->format('Y-m-d H:i') }} — {{ $event->actor?->name ?: 'النظام' }}</div></div>
            @empty<div class="empty">لا يوجد نشاط مسجل.</div>@endforelse
        </div></div></article>
    </section>
    <section class="card" style="margin-top: 20px;">
        <div class="card-body"><div class="section-heading"><h2>أحدث الرخص</h2><span class="muted">عرض آخر 10 رخص مرتبطة بالعميل</span></div></div>
        <div class="table-wrap"><table><thead><tr><th>License ID</th><th>المنتج</th><th>الباقة</th><th>الحالة</th><th>انتهاء الرخصة</th></tr></thead><tbody>
        @forelse ($customer->licenses as $license)
            <tr><td>{{ $license->license_id }}</td><td>{{ $license->product?->name ?: 'غير محدد' }}</td><td>{{ $license->plan?->name ?: 'Custom' }}</td><td>{{ $license->status }}</td><td>{{ $license->expires_at?->format('Y-m-d') ?: 'غير محدد' }}</td></tr>
        @empty<tr><td colspan="5" class="empty">لا توجد رخص مرتبطة بهذا العميل حتى الآن.</td></tr>@endforelse
        </tbody></table></div>
    </section>
@endsection
