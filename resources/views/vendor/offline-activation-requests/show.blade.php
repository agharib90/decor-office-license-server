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

    @if ($activationRequest->status === \App\Models\OfflineActivationRequest::STATUS_PENDING)
        <section class="card">
            <div class="card-body">
                <div class="section-heading">
                    <div>
                        <h2>ربط الطلب وإصدار الرخصة</h2>
                        <p>اختر ترخيصًا مطابقًا للمنتج ونوع التشغيل. سيتم إنشاء التثبيت وتوقيع الرخصة ثم تشفيرها لمفتاح هذا الجهاز فقط.</p>
                    </div>
                </div>

                @if ($licenseOptions->isEmpty())
                    <div class="empty">لا يوجد ترخيص صالح ومطابق لهذا الطلب حاليًا.</div>
                @else
                    <form method="POST" action="{{ route('vendor.offline-activation-requests.issue', $activationRequest) }}">
                        @csrf
                        <div style="max-width: 720px; margin-bottom: 16px;">
                            <label for="license_id">ترخيص العميل</label>
                            <select id="license_id" name="license_id" required>
                                <option value="">اختر الترخيص</option>
                                @foreach ($licenseOptions as $license)
                                    <option value="{{ $license->id }}" @selected((int) old('license_id') === $license->id)>
                                        {{ $license->customer->name }} — {{ $license->license_id }} — {{ $license->plan?->name_ar ?? $license->plan?->code }}
                                    </option>
                                @endforeach
                            </select>
                            @error('license_id')
                                <div class="error">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="actions">
                            <button class="button button-primary" type="submit" onclick="return confirm('سيتم ربط هذا الطلب بالترخيص المختار وإصدار ملف رخصة نهائي. هل تريد المتابعة؟')">إصدار ملف الرخصة</button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    @elseif ($activationRequest->status === \App\Models\OfflineActivationRequest::STATUS_ISSUED)
        <section class="grid grid-2" style="align-items: start;">
            <div class="card"><div class="card-body">
                <div class="section-heading"><h2>الرخصة المرتبطة</h2></div>
                <dl class="details-list">
                    <div><dt>العميل</dt><dd>{{ $activationRequest->license?->customer?->name ?? 'غير متاح' }}</dd></div>
                    <div><dt>معرّف الرخصة</dt><dd class="code">{{ $activationRequest->license?->license_id ?? 'غير متاح' }}</dd></div>
                    <div><dt>الخطة</dt><dd>{{ $activationRequest->license?->plan?->name_ar ?? $activationRequest->license?->plan?->code ?? 'غير متاح' }}</dd></div>
                    <div><dt>معرّف التثبيت</dt><dd class="code">{{ $activationRequest->installation?->installation_id ?? $activationRequest->installation_id }}</dd></div>
                    <div><dt>أصدرها</dt><dd>{{ $activationRequest->issuedBy?->name ?? 'النظام' }}</dd></div>
                    <div><dt>تاريخ الإصدار</dt><dd>{{ $activationRequest->issued_at?->format('Y-m-d H:i:s') ?? 'غير متاح' }}</dd></div>
                </dl>
            </div></div>

            <div class="card"><div class="card-body">
                <div class="section-heading"><h2>ملف الرخصة</h2></div>
                <dl class="details-list">
                    <div><dt>اسم الملف</dt><dd class="code">{{ $activationRequest->license_filename }}</dd></div>
                    <div><dt>SHA-256</dt><dd class="code" style="overflow-wrap:anywhere">{{ $activationRequest->license_file_sha256 }}</dd></div>
                </dl>
                <div class="actions" style="margin-top: 16px;">
                    <a class="button button-primary" href="{{ route('vendor.offline-activation-requests.download', $activationRequest) }}">تنزيل ملف الرخصة المشفّر</a>
                    @if ($activationRequest->license)
                        <a class="button button-secondary" href="{{ route('vendor.licenses.show', $activationRequest->license) }}">فتح الترخيص</a>
                    @endif
                </div>
            </div></div>
        </section>
    @else
        <section class="card">
            <div class="card-body">
                <div class="section-heading"><h2>الطلب مغلق</h2></div>
                <p>لا يمكن إصدار ملف رخصة من الحالة الحالية لهذا الطلب.</p>
            </div>
        </section>
    @endif
@endsection
