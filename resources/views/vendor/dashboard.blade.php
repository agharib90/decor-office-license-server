@extends('layouts.vendor')

@section('title', 'لوحة البائع')

@section('content')
    <section class="page-heading">
        <div>
            <h1>مرحبًا بك في لوحة إدارة التراخيص</h1>
            <p>بوابة البائع مؤمنة بنظام جلسات Laravel والتحقق من حالة الحساب ودوره قبل السماح بالوصول.</p>
        </div>
    </section>

    <section class="grid grid-4">
        <a class="card stat" href="{{ route('vendor.customers.index') }}">
            <span>إدارة العملاء</span>
            <strong>العملاء</strong>
            <span class="badge badge-active">متاح الآن</span>
        </a>
        <a class="card stat" href="{{ route('vendor.licenses.index') }}">
            <span>إصدار وإدارة</span>
            <strong>الرخص</strong>
            <span class="badge badge-active">متاح الآن</span>
        </a>
        <article class="card stat"><span>متابعة</span><strong>التثبيتات</strong><span class="muted">قيد التخطيط</span></article>
        <article class="card stat"><span>المراجعة والتتبع</span><strong>سجل الأحداث</strong><span class="muted">قيد التخطيط</span></article>
    </section>
@endsection
