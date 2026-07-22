@extends('layouts.vendor')

@section('title', 'تعديل الوحدة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>تعديل الوحدة</h1>
            <p class="code">{{ $module->code }}</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.modules.update', $module) }}">
                @csrf
                @method('PUT')
                @include('vendor.catalog.modules._form', [
                    'product' => $module->product,
                    'submitLabel' => 'حفظ التعديلات',
                    'cancelUrl' => route('vendor.catalog.modules.show', $module),
                ])
            </form>
        </div>
    </section>
@endsection
