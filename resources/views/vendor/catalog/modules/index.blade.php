@extends('layouts.vendor')

@section('title', 'وحدات المنتج')

@section('content')
    <section class="page-heading">
        <div>
            <h1>وحدات {{ $product->name_ar }}</h1>
            <p>إدارة وحدات المنتج وترتيبها وحالتها واعتمادياتها.</p>
        </div>
        <div class="actions">
            <a class="button button-secondary" href="{{ route('vendor.catalog.products.show', $product) }}">تفاصيل المنتج</a>
            <a class="button button-primary" href="{{ route('vendor.catalog.products.modules.create', $product) }}">إضافة وحدة</a>
        </div>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" method="GET" action="{{ route('vendor.catalog.products.modules.index', $product) }}">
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
                <div class="actions">
                    <button class="button button-primary" type="submit">تطبيق</button>
                    <a class="button button-secondary" href="{{ route('vendor.catalog.products.modules.index', $product) }}">إعادة ضبط</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>الترتيب</th>
                        <th>الكود</th>
                        <th>الوحدة</th>
                        <th>الحالة</th>
                        <th>تعتمد على</th>
                        <th>تعتمد عليها</th>
                        <th>الخطط</th>
                        <th>التراخيص</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($modules as $module)
                    <tr>
                        <td>{{ $module->sort_order }}</td>
                        <td><strong class="code">{{ $module->code }}</strong></td>
                        <td>
                            <strong>{{ $module->name_ar }}</strong>
                            <div class="muted">{{ $module->name_en ?: 'لا يوجد اسم إنجليزي' }}</div>
                        </td>
                        <td>
                            <span @class([
                                'badge',
                                'badge-active' => $module->is_active,
                                'badge-suspended' => ! $module->is_active,
                            ])>{{ $module->is_active ? 'نشطة' : 'غير نشطة' }}</span>
                        </td>
                        <td>{{ $module->dependencies_count }}</td>
                        <td>{{ $module->dependents_count }}</td>
                        <td>{{ $module->plans_count }}</td>
                        <td>{{ $module->licenses_count }}</td>
                        <td>
                            <div class="actions">
                                <a class="button button-secondary" href="{{ route('vendor.catalog.modules.show', $module) }}">عرض</a>
                                <a class="button button-secondary" href="{{ route('vendor.catalog.modules.edit', $module) }}">تعديل</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">لا توجد وحدات مطابقة.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($modules->hasPages())
            <nav class="pagination" aria-label="صفحات الوحدات">
                @if ($modules->onFirstPage())
                    <span class="muted">السابق</span>
                @else
                    <a class="button button-secondary" href="{{ $modules->previousPageUrl() }}">السابق</a>
                @endif

                <span class="muted">صفحة {{ $modules->currentPage() }} من {{ $modules->lastPage() }}</span>

                @if ($modules->hasMorePages())
                    <a class="button button-secondary" href="{{ $modules->nextPageUrl() }}">التالي</a>
                @else
                    <span class="muted">التالي</span>
                @endif
            </nav>
        @endif
    </section>
@endsection
