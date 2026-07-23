@extends('layouts.vendor')

@section('title', 'مراجعة طلب التفعيل')

@section('content')
    <section class="page-heading">
        <div>
            <h1>مراجعة طلب التفعيل</h1>
            <p class="code">{{ $activationRequest->request_id }}</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.offline-activation-requests.index') }}">كل الطلبات</a>
            <a class="button button-primary" href="{{ route('vendor.offline-activation-requests.create') }}">استيراد طلب آخر</a>
        </div>
    </section>

    <section class="grid grid-4" style="margin-bottom: 20px;">
        <div class="card stat"><span>الحالة</span><strong>{{ $statusLabels[$activationRequest->status] ?? $activationRequest->status }}</strong></div>
        <div class="card stat"><span>المنتج</span><strong>{{ $activationRequest->product->name_ar }}</strong></div>
        <div class="card stat"><span>الجهاز</span><strong>{{ $activationRequest->machine_name ?: 'غير معروف' }}</strong></div>
        <div class="card stat"><span>الإصدار</span><strong>{{ $activationRequest->application_version ?: 'غير معروف' }}</strong></div>
    </section>

    <section class="grid grid-2" style="align-items: start; margin-bottom: 20px;">
        <div class="card"><div class="card-body">
            <div class="section-heading"><h2>بيانات الطلب</h2></div>
            <dl class="details-list">
                <div><dt>معرّف الطلب</dt><dd class="code">{{ $activationRequest->request_id }}</dd></div>
                <div><dt>معرّف التثبيت</dt><dd class="code">{{ $activationRequest->installation_id }}</dd></div>
                <div><dt>المنتج</dt><dd>{{ $activationRequest->product->name_ar }} ({{ $activationRequest->product->code }})</dd></div>
                <div><dt>نوع التشغيل</dt><dd>{{ $deploymentLabels[$activationRequest->deployment_mode] ?? $activationRequest->deployment_mode }}</dd></div>
                <div><dt>تاريخ إنشاء الطلب</dt><dd>{{ $activationRequest->generated_at->format('Y-m-d H:i:s') }}</dd></div>
                <div><dt>تاريخ الاستيراد</dt><dd>{{ $activationRequest->imported_at->format('Y-m-d H:i:s') }}</dd></div>
                <div><dt>قام بالاستيراد</dt><dd>{{ $activationRequest->importedBy?->name ?? 'النظام' }}</dd></div>
            </dl>
        </div></div>

        <div class="card"><div class="card-body">
            <div class="section-heading"><h2>هوية الجهاز المشفّرة</h2></div>
            <dl class="details-list">
                <div><dt>اسم الجهاز</dt><dd>{{ $activationRequest->machine_name ?: 'غير معروف' }}</dd></div>
                <div><dt>إصدار التطبيق</dt><dd>{{ $activationRequest->application_version ?: 'غير معروف' }}</dd></div>
                <div><dt>بصمة الجهاز</dt><dd class="code" style="overflow-wrap:anywhere">{{ $activationRequest->device_fingerprint }}</dd></div>
                <div><dt>معرّف مفتاح الجهاز</dt><dd class="code">{{ $deviceKeyId }}</dd></div>
                <div><dt>بصمة الملف</dt><dd class="code" style="overflow-wrap:anywhere">{{ $activationRequest->file_sha256 }}</dd></div>
            </dl>
        </div></div>
    </section>

    <section class="card">
        <div class="card-body">
            <div class="section-heading"><h2>الخطوة التالية</h2></div>
            <p>الطلب محفوظ الآن للمراجعة فقط. ربطه بترخيص العميل وإنشاء ملف الرخصة المشفّر سيتم إضافته في المرحلة التالية.</p>
        </div>
    </section>
@endsection
