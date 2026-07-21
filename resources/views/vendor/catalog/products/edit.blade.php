@extends('layouts.vendor')

@section('title', 'تعديل المنتج')

@section('content')
    <section class="page-heading">
        <div>
            <h1>تعديل المنتج</h1>
            <p class="code">{{ $product->code }}</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.products.update', $product) }}">
                @csrf
                @method('PUT')
                @include('vendor.catalog.products._form', [
                    'submitLabel' => 'حفظ التعديلات',
                    'cancelUrl' => route('vendor.catalog.products.show', $product),
                ])
            </form>
        </div>
    </section>
@endsection
