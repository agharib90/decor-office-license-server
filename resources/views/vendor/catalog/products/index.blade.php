@extends('layouts.vendor')

@section('title', 'المنتجات')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إدارة المنتجات</h1>
            <p>إدارة المنتجات الأساسية التي تُبنى عليها الوحدات والخطط والتراخيص.</p>
        </div>
        <a class="button button-primary" href="{{ route('vendor.catalog.products.create') }}">إضافة منتج</a>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" method="GET" action="{{ route('vendor.catalog.products.index') }}">
                <div>
                    <label for="q">البحث</label>
                    <input id="q" name="q" value="{{ $search }}" placeholder="الكود أو الاسم العربي أو الإنجليزي">
                </div>
                <div>
                    <label for="status">الحالة</label>
                    <select id="status" name="status">
                        <option value="">كل الحالات</option>
                        <option value="active" @selected($status === 'active')>نشط</option>
                        <option value="inactive" @selected($status === 'inactive')>غير نشط</option>
                    </select>
                </div>
                <div class="actions">
                    <button class="button button-primary" type="submit">تطبيق</button>
                    <a class="button button-secondary" href="{{ route('vendor.catalog.products.index') }}">إعادة ضبط</a>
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
                        <th>المنتج</th>
                        <th>الحالة</th>
                        <th>الوحدات</th>
                        <th>الخطط</th>
                        <th>التراخيص</th>
                        <th>آخر تحديث</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td><strong class="code">{{ $product->code }}</strong></td>
                        <td>
                            <strong>{{ $product->name_ar }}</strong>
                            <div class="muted">{{ $product->name_en ?: 'لا يوجد اسم إنجليزي' }}</div>
                        </td>
                        <td>
                            <span @class([
                                'badge',
                                'badge-active' => $product->is_active,
                                'badge-suspended' => ! $product->is_active,
                            ])>
                                {{ $product->is_active ? 'نشط' : 'غير نشط' }}
                            </span>
                        </td>
                        <td>{{ $product->modules_count }}</td>
                        <td>{{ $product->plans_count }}</td>
                        <td>{{ $product->licenses_count }}</td>
                        <td>{{ $product->updated_at->format('Y-m-d H:i') }}</td>
                        <td>
                            <div class="actions">
                                <a class="button button-secondary" href="{{ route('vendor.catalog.products.show', $product) }}">عرض</a>
                                <a class="button button-secondary" href="{{ route('vendor.catalog.products.edit', $product) }}">تعديل</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">لا توجد منتجات مطابقة.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($products->hasPages())
            <nav class="pagination" aria-label="صفحات المنتجات">
                @if ($products->onFirstPage())
                    <span class="muted">السابق</span>
                @else
                    <a class="button button-secondary" href="{{ $products->previousPageUrl() }}">السابق</a>
                @endif

                <span class="muted">صفحة {{ $products->currentPage() }} من {{ $products->lastPage() }}</span>

                @if ($products->hasMorePages())
                    <a class="button button-secondary" href="{{ $products->nextPageUrl() }}">التالي</a>
                @else
                    <span class="muted">التالي</span>
                @endif
            </nav>
        @endif
    </section>
@endsection
