@extends('layouts.vendor')

@section('title', 'تعديل الترخيص')

@section('content')
    <section class="page-heading"><div><h1>تعديل الترخيص</h1><p class="code">{{ $license->license_id }}</p></div></section>
    <section class="card"><div class="card-body"><form method="POST" action="{{ route('vendor.licenses.update', $license) }}">@csrf @method('PUT') @include('vendor.licenses._form', ['submitLabel' => 'حفظ التعديلات', 'cancelUrl' => route('vendor.licenses.show', $license)])</form></div></section>
@endsection
