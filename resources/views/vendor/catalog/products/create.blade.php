@extends('layouts.vendor')

@section('title', 'إضافة منتج')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إضافة منتج</h1>
            <p>أنشئ المنتج الأساسي قبل إضافة وحداته وخططه.</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.products.store') }}">
                @csrf
                @include('vendor.catalog.products._form', [
                    'product' => null,
                    'submitLabel' => 'إنشاء المنتج',
                    'cancelUrl' => route('vendor.catalog.products.index'),
                ])
            </form>
        </div>
    </section>
@endsection
