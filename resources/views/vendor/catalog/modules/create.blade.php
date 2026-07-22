@extends('layouts.vendor')

@section('title', 'إضافة وحدة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إضافة وحدة</h1>
            <p>أضف وحدة جديدة إلى كتالوج المنتج وحدد اعتمادياتها.</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.products.modules.store', $product) }}">
                @csrf
                @include('vendor.catalog.modules._form', [
                    'module' => null,
                    'selectedDependencyIds' => [],
                    'submitLabel' => 'إنشاء الوحدة',
                    'cancelUrl' => route('vendor.catalog.products.modules.index', $product),
                ])
            </form>
        </div>
    </section>
@endsection
