@extends('layouts.vendor')

@section('title', 'استيراد طلب تفعيل')

@section('content')
    <section class="page-heading">
        <div>
            <h1>استيراد طلب تفعيل مشفّر</h1>
            <p>ارفع ملف <span class="code">.doreq</span> الصادر من نسخة Decor Office. سيتم فك تشفيره والتحقق منه ثم حفظه للمراجعة فقط.</p>
        </div>
        <a class="button button-secondary" href="{{ route('vendor.offline-activation-requests.index') }}">كل الطلبات</a>
    </section>

    <section class="grid grid-2" style="align-items: start;">
        <div class="card">
            <div class="card-body">
                <div class="section-heading"><h2>ملف طلب التفعيل</h2></div>

                <form method="POST" action="{{ route('vendor.offline-activation-requests.store') }}" enctype="multipart/form-data">
                    @csrf

                    <div style="margin-bottom: 18px;">
                        <label for="activation_file">ملف الطلب المشفّر</label>
                        <input id="activation_file" name="activation_file" type="file" accept=".doreq" required>
                        @error('activation_file')
                            <div class="notice" style="margin-top: 10px;">{{ $message }}</div>
                        @enderror
                    </div>

                    <button class="button button-primary" type="submit">فك التشفير واستيراد الطلب</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="section-heading"><h2>ضوابط الاستيراد</h2></div>
                <dl class="details-list">
                    <div><dt>مفتاح الخادم المستهدف</dt><dd class="code">{{ $serverKeyId }}</dd></div>
                    <div><dt>الحد الأقصى</dt><dd>64 كيلوبايت</dd></div>
                    <div><dt>الامتداد</dt><dd class="code">.doreq</dd></div>
                    <div><dt>النتيجة</dt><dd>حفظ الطلب بحالة «قيد المراجعة» دون إصدار رخصة.</dd></div>
                </dl>
                <p class="muted" style="margin-top: 16px;">يتم رفض الملفات المعدّلة، الملفات الموجّهة إلى خادم آخر، الطلبات المكررة، والمنتجات غير المسجلة.</p>
            </div>
        </div>
    </section>
@endsection
