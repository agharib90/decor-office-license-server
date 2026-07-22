@extends('layouts.vendor')

@section('title', 'تفاصيل الوحدة')

@section('content')
    <section class="page-heading">
        <div>
            <h1>{{ $module->name_ar }}</h1>
            <p>
                {{ $module->product->name_ar }}
                — <span class="code">{{ $module->code }}</span>
            </p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.catalog.products.modules.index', $module->product) }}">كل الوحدات</a>
            <a class="button button-primary" href="{{ route('vendor.catalog.modules.edit', $module) }}">تعديل الوحدة</a>
        </div>
    </section>

    <section class="grid grid-4" style="margin-bottom: 20px;">
        <div class="card stat">
            <span>الحالة</span>
            <strong>
                <span @class([
                    'badge',
                    'badge-active' => $module->is_active,
                    'badge-suspended' => ! $module->is_active,
                ])>{{ $module->is_active ? 'نشطة' : 'غير نشطة' }}</span>
            </strong>
        </div>
        <div class="card stat"><span>تعتمد على</span><strong>{{ $module->dependencies_count }}</strong></div>
        <div class="card stat"><span>الخطط</span><strong>{{ $module->plans_count }}</strong></div>
        <div class="card stat"><span>التراخيص</span><strong>{{ $module->licenses_count }}</strong></div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <div class="section-heading"><h2>بيانات الوحدة</h2></div>
            <dl class="details-list">
                <div><dt>الكود</dt><dd class="code">{{ $module->code }}</dd></div>
                <div><dt>الترتيب</dt><dd>{{ $module->sort_order }}</dd></div>
                <div><dt>الاسم العربي</dt><dd>{{ $module->name_ar }}</dd></div>
                <div><dt>الاسم الإنجليزي</dt><dd>{{ $module->name_en ?: 'غير محدد' }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="grid grid-3" style="align-items: start; margin-bottom: 20px;">
        <div class="card">
            <div class="card-body">
                <div class="section-heading"><h2>تعتمد على</h2><span class="muted">{{ $module->dependencies_count }}</span></div>
                <div class="timeline">
                    @forelse ($module->dependencies as $dependency)
                        <a class="timeline-item" href="{{ route('vendor.catalog.modules.show', $dependency) }}">
                            <strong>{{ $dependency->name_ar }}</strong>
                            <div class="muted code">{{ $dependency->code }}</div>
                        </a>
                    @empty
                        <div class="empty">لا توجد اعتماديات.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="section-heading"><h2>وحدات تعتمد عليها</h2><span class="muted">{{ $module->dependents_count }}</span></div>
                <div class="timeline">
                    @forelse ($module->dependents as $dependent)
                        <a class="timeline-item" href="{{ route('vendor.catalog.modules.show', $dependent) }}">
                            <strong>{{ $dependent->name_ar }}</strong>
                            <div class="muted code">{{ $dependent->code }}</div>
                        </a>
                    @empty
                        <div class="empty">لا توجد وحدات تعتمد عليها.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="section-heading"><h2>الخطط</h2><span class="muted">{{ $module->plans_count }}</span></div>
                <div class="timeline">
                    @forelse ($module->plans as $plan)
                        <article class="timeline-item">
                            <strong>{{ $plan->name_ar }}</strong>
                            <div class="muted code">{{ $plan->code }}</div>
                        </article>
                    @empty
                        <div class="empty">الوحدة غير مرتبطة بخطط.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <div class="section-heading"><h2>سجل الوحدة</h2><span class="muted">آخر 20 حدثًا</span></div>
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
