@extends('layouts.vendor')

@section('title', 'إضافة خطة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إضافة خطة</h1>
            <p>أنشئ باقة جديدة وحدد الوحدات المتاحة ضمنها.</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.products.plans.store', $product) }}">
                @csrf
                @include('vendor.catalog.plans._form', [
                    'plan' => null,
                    'selectedModuleIds' => [],
                    'submitLabel' => 'إنشاء الخطة',
                    'cancelUrl' => route('vendor.catalog.products.plans.index', $product),
                ])
            </form>
        </div>
    </section>
@endsection
