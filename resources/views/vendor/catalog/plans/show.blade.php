@extends('layouts.vendor')

@section('title', 'تفاصيل الخطة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>{{ $plan->name_ar }}</h1>
            <p>
                {{ $plan->product->name_ar }}
                — <span class="code">{{ $plan->code }}</span>
            </p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.catalog.products.plans.index', $plan->product) }}">كل الخطط</a>
            <a class="button button-primary" href="{{ route('vendor.catalog.plans.edit', $plan) }}">تعديل الخطة</a>
        </div>
    </section>

    <section class="grid grid-4" style="margin-bottom: 20px;">
        <div class="card stat">
            <span>الحالة</span>
            <strong>
                <span @class([
                    'badge',
                    'badge-active' => $plan->is_active,
                    'badge-suspended' => ! $plan->is_active,
                ])>{{ $plan->is_active ? 'نشطة' : 'غير نشطة' }}</span>
            </strong>
        </div>
        <div class="card stat"><span>النوع</span><strong>{{ $plan->is_custom ? 'مخصصة' : 'ثابتة' }}</strong></div>
        <div class="card stat"><span>الوحدات</span><strong>{{ $plan->modules_count }}</strong></div>
        <div class="card stat"><span>التراخيص</span><strong>{{ $plan->licenses_count }}</strong></div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <div class="section-heading"><h2>بيانات الخطة</h2></div>
            <dl class="details-list">
                <div><dt>الكود</dt><dd class="code">{{ $plan->code }}</dd></div>
                <div><dt>الحد الافتراضي للمستخدمين</dt><dd>{{ $plan->default_max_users }}</dd></div>
                <div><dt>الاسم العربي</dt><dd>{{ $plan->name_ar }}</dd></div>
                <div><dt>الاسم الإنجليزي</dt><dd>{{ $plan->name_en ?: 'غير محدد' }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <div class="section-heading">
                <h2>وحدات الخطة</h2>
                <span class="muted">{{ $plan->modules_count }} وحدة</span>
            </div>
            <div class="timeline">
                @forelse ($plan->modules as $module)
                    <a class="timeline-item" href="{{ route('vendor.catalog.modules.show', $module) }}">
                        <strong>{{ $module->name_ar }}</strong>
                        <div class="muted">
                            <span class="code">{{ $module->code }}</span>
                            — {{ $module->is_active ? 'نشطة' : 'غير نشطة' }}
                        </div>
                    </a>
                @empty
                    <div class="empty">الخطة لا تحتوي على وحدات.</div>
                @endforelse
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <div class="section-heading"><h2>سجل الخطة</h2><span class="muted">آخر 20 حدثًا</span></div>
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
