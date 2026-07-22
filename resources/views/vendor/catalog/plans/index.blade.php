@extends('layouts.vendor')

@section('title', 'خطط المنتج')

@section('content')
    <section class="page-heading">
        <div>
            <h1>خطط {{ $product->name_ar }}</h1>
            <p>إدارة باقات المنتج وربط كل خطة بالوحدات المناسبة.</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.catalog.products.show', $product) }}">تفاصيل المنتج</a>
            <a class="button button-primary" href="{{ route('vendor.catalog.products.plans.create', $product) }}">إضافة خطة</a>
        </div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" method="GET" action="{{ route('vendor.catalog.products.plans.index', $product) }}">
                <div>
                    <label for="q">البحث</label>
                    <input id="q" name="q" value="{{ $search }}" placeholder="الكود أو الاسم العربي أو الإنجليزي">
                </div>
                <div>
                    <label for="status">الحالة</label>
                    <select id="status" name="status">
                        <option value="">كل الحالات</option>
                        <option value="active" @selected($status === 'active')>نشطة</option>
                        <option value="inactive" @selected($status === 'inactive')>غير نشطة</option>
                    </select>
                </div>
                <div>
                    <label for="type">النوع</label>
                    <select id="type" name="type">
                        <option value="">كل الأنواع</option>
                        <option value="fixed" @selected($type === 'fixed')>ثابتة</option>
                        <option value="custom" @selected($type === 'custom')>مخصصة</option>
                    </select>
                </div>
                <div class="actions">
                    <button class="button button-primary" type="submit">تطبيق</button>
                    <a class="button button-secondary" href="{{ route('vendor.catalog.products.plans.index', $product) }}">إعادة ضبط</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>الكود</th>
                        <th>الخطة</th>
                        <th>النوع</th>
                        <th>الحالة</th>
                        <th>المستخدمون</th>
                        <th>الوحدات</th>
                        <th>التراخيص</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($plans as $plan)
                    <tr>
                        <td><strong class="code">{{ $plan->code }}</strong></td>
                        <td>
                            <strong>{{ $plan->name_ar }}</strong>
                            <div class="muted">{{ $plan->name_en ?: 'لا يوجد اسم إنجليزي' }}</div>
                        </td>
                        <td>{{ $plan->is_custom ? 'مخصصة' : 'ثابتة' }}</td>
                        <td>
                            <span @class([
                                'badge',
                                'badge-active' => $plan->is_active,
                                'badge-suspended' => ! $plan->is_active,
                            ])>{{ $plan->is_active ? 'نشطة' : 'غير نشطة' }}</span>
                        </td>
                        <td>{{ $plan->default_max_users }}</td>
                        <td>{{ $plan->modules_count }}</td>
                        <td>{{ $plan->licenses_count }}</td>
                        <td>
                            <div class="actions">
                                <a class="button button-secondary" href="{{ route('vendor.catalog.plans.show', $plan) }}">عرض</a>
                                <a class="button button-secondary" href="{{ route('vendor.catalog.plans.edit', $plan) }}">تعديل</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">لا توجد خطط مطابقة.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($plans->hasPages())
            <nav class="pagination" aria-label="صفحات الخطط">
                @if ($plans->onFirstPage())
                    <span class="muted">السابق</span>
                @else
                    <a class="button button-secondary" href="{{ $plans->previousPageUrl() }}">السابق</a>
                @endif

                <span class="muted">صفحة {{ $plans->currentPage() }} من {{ $plans->lastPage() }}</span>

                @if ($plans->hasMorePages())
                    <a class="button button-secondary" href="{{ $plans->nextPageUrl() }}">التالي</a>
                @else
                    <span class="muted">التالي</span>
                @endif
            </nav>
        @endif
    </section>
@endsection
