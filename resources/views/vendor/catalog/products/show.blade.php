@extends('layouts.vendor')

@section('title', 'تفاصيل المنتج')

@section('content')
    <section class="page-heading">
        <div>
            <h1>{{ $product->name_ar }}</h1>
            <p class="code">{{ $product->code }}</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.catalog.products.index') }}">كل المنتجات</a>
            <a class="button button-primary" href="{{ route('vendor.catalog.products.edit', $product) }}">تعديل المنتج</a>
        </div>
    </section>

    <section class="grid grid-4" style="margin-bottom: 20px;">
        <div class="card stat">
            <span>الحالة</span>
            <strong>
                <span @class([
                    'badge',
                    'badge-active' => $product->is_active,
                    'badge-suspended' => ! $product->is_active,
                ])>{{ $product->is_active ? 'نشط' : 'غير نشط' }}</span>
            </strong>
        </div>
        <div class="card stat"><span>الوحدات</span><strong>{{ $product->modules_count }}</strong></div>
        <div class="card stat"><span>الخطط</span><strong>{{ $product->plans_count }}</strong></div>
        <div class="card stat"><span>التراخيص</span><strong>{{ $product->licenses_count }}</strong></div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <div class="section-heading"><h2>بيانات المنتج</h2></div>
            <dl class="details-list">
                <div><dt>الكود</dt><dd class="code">{{ $product->code }}</dd></div>
                <div><dt>الاسم العربي</dt><dd>{{ $product->name_ar }}</dd></div>
                <div><dt>الاسم الإنجليزي</dt><dd>{{ $product->name_en ?: 'غير محدد' }}</dd></div>
                <div><dt>آخر تحديث</dt><dd>{{ $product->updated_at->format('Y-m-d H:i') }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="grid grid-2" style="align-items: start; margin-bottom: 20px;">
        <div class="card">
            <div class="card-body">
                <div class="section-heading">
                    <h2>الوحدات</h2>
                    <div class="actions">
                        <span class="muted">{{ $product->modules->count() }} وحدة</span>
                        <a class="button button-secondary" href="{{ route('vendor.catalog.products.modules.index', $product) }}">إدارة الوحدات</a>
                    </div>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>الكود</th><th>الاسم</th><th>الحالة</th><th>الخطط</th><th>التراخيص</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($product->modules as $module)
                        <tr>
                            <td class="code">{{ $module->code }}</td>
                            <td>{{ $module->name_ar }}</td>
                            <td>{{ $module->is_active ? 'نشطة' : 'غير نشطة' }}</td>
                            <td>{{ $module->plans_count }}</td>
                            <td>{{ $module->licenses_count }}</td>
                            <td><a class="button button-secondary" href="{{ route('vendor.catalog.modules.show', $module) }}">عرض</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty">لا توجد وحدات بعد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="section-heading">
                    <h2>الخطط</h2>
                    <div class="actions">
                        <span class="muted">{{ $product->plans->count() }} خطة</span>
                        <a class="button button-secondary" href="{{ route('vendor.catalog.products.plans.index', $product) }}">إدارة الخطط</a>
                    </div>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>الكود</th><th>الاسم</th><th>الحالة</th><th>الوحدات</th><th>التراخيص</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($product->plans as $plan)
                        <tr>
                            <td class="code">{{ $plan->code }}</td>
                            <td>{{ $plan->name_ar }}</td>
                            <td>{{ $plan->is_active ? 'نشطة' : 'غير نشطة' }}</td>
                            <td>{{ $plan->modules_count }}</td>
                            <td>{{ $plan->licenses_count }}</td>
                            <td><a class="button button-secondary" href="{{ route('vendor.catalog.plans.show', $plan) }}">عرض</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty">لا توجد خطط بعد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <div class="section-heading"><h2>سجل المنتج</h2><span class="muted">آخر 20 حدثًا</span></div>
            <div class="timeline">
                @forelse ($events as $event)
                    <article class="timeline-item">
                        <strong>{{ $event->message ?: $event->event_type }}</strong>
                        <div class="muted">
                            {{ $event->occurred_at->format('Y-m-d H:i') }}
                            — {{ $event->actor?->name ?? 'النظام' }}
                            — {{ $event->event_type }}
                        </div>
                    </article>
                @empty
                    <div class="empty">لا توجد أحداث مسجلة.</div>
                @endforelse
            </div>
        </div>
    </section>
@endsection
