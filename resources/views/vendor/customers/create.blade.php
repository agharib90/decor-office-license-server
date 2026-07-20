@extends('layouts.vendor')
@section('title', 'إضافة عميل')
@section('content')
    <section class="page-heading"><div><h1>إضافة عميل</h1><p>أدخل بيانات العميل الأساسية. يمكن إنشاء الرخص وربطها به في المرحلة التالية.</p></div></section>
    <section class="card"><div class="card-body"><form method="POST" action="{{ route('vendor.customers.store') }}">@csrf @include('vendor.customers._form', ['customer' => null, 'submitLabel' => 'حفظ العميل', 'cancelUrl' => route('vendor.customers.index')])</form></div></section>
@endsection
