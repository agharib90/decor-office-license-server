@extends('layouts.vendor')
@section('title', 'تعديل العميل')
@section('content')
    <section class="page-heading"><div><h1>تعديل العميل</h1><p>{{ $customer->customer_code }} — {{ $customer->name }}</p></div></section>
    <section class="card"><div class="card-body"><form method="POST" action="{{ route('vendor.customers.update', $customer) }}">@csrf @method('PUT') @include('vendor.customers._form', ['customer' => $customer, 'submitLabel' => 'حفظ التعديلات', 'cancelUrl' => route('vendor.customers.show', $customer)])</form></div></section>
@endsection
