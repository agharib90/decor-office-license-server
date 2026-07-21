@extends('layouts.vendor')

@section('title', 'إضافة ترخيص')

@section('content')
    <section class="page-heading"><div><h1>إضافة ترخيص</h1><p>اربط الترخيص بعميل ومنتج وخطة، وحدد حالته وفترته والوحدات المفعّلة.</p></div></section>
    <section class="card"><div class="card-body"><form method="POST" action="{{ route('vendor.licenses.store') }}">@csrf @include('vendor.licenses._form', ['submitLabel' => 'إنشاء الترخيص', 'cancelUrl' => route('vendor.licenses.index')])</form></div></section>
@endsection
