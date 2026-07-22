@extends('layouts.vendor')

@section('title', 'تسجيل تثبيت')

@section('content')
<section class="page-heading">
    <div><h1>تسجيل تثبيت يدوي</h1><p>إنشاء معرّف تثبيت جديد مرتبط بالترخيص.</p></div>
    <a class="button button-secondary" href="{{ route('vendor.licenses.show', $license) }}">العودة إلى الترخيص</a>
</section>

<section class="card" style="margin-bottom:20px"><div class="card-body">
    <dl class="details-list">
        <div><dt>العميل</dt><dd>{{ $license->customer->name }}</dd></div>
        <div><dt>المنتج</dt><dd>{{ $license->product->name_ar }}</dd></div>
        <div><dt>معرّف الترخيص</dt><dd class="code">{{ $license->license_id }}</dd></div>
        <div><dt>حالة الترخيص</dt><dd>{{ $license->status }}</dd></div>
    </dl>
</div></section>

<section class="card"><div class="card-body">
<form method="POST" action="{{ route('vendor.licenses.installations.store', $license) }}">
    @csrf
    <div class="grid grid-2">
        <div class="field">
            <label for="machine_name">اسم الجهاز أو الخادم *</label>
            <input id="machine_name" name="machine_name" value="{{ old('machine_name') }}" maxlength="255" required>
        </div>
        <div class="field">
            <label for="application_version">إصدار التطبيق</label>
            <input id="application_version" name="application_version" value="{{ old('application_version') }}" maxlength="80" dir="ltr">
        </div>
        <div class="field">
            <label for="last_ip_address">عنوان IP</label>
            <input id="last_ip_address" name="last_ip_address" value="{{ old('last_ip_address') }}" maxlength="45" dir="ltr">
        </div>
    </div>
    <div class="notice">معرّف التثبيت يُنشأ تلقائيًا، وآخر اتصال سيظل فارغًا حتى بدء تكامل Heartbeat.</div>
    <div class="actions">
        <button class="button button-primary" type="submit">تسجيل التثبيت</button>
        <a class="button button-secondary" href="{{ route('vendor.licenses.show', $license) }}">إلغاء</a>
    </div>
</form>
</div></section>
@endsection
