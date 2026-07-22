@extends('layouts.vendor')

@section('title', 'تعديل الخطة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>تعديل الخطة</h1>
            <p class="code">{{ $plan->code }}</p>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('vendor.catalog.plans.update', $plan) }}">
                @csrf
                @method('PUT')
                @include('vendor.catalog.plans._form', [
                    'product' => $plan->product,
                    'submitLabel' => 'حفظ التعديلات',
                    'cancelUrl' => route('vendor.catalog.plans.show', $plan),
                ])
            </form>
        </div>
    </section>
@endsection
