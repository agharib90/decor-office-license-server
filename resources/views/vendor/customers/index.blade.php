@extends('layouts.vendor')

@section('title', 'العملاء')

@section('content')
    <section class="page-heading">
        <div>
            <h1>إدارة العملاء</h1>
            <p>البحث في العملاء ومراجعة حالتهم وعدد الرخص وآخر نشاط مسجل.</p>
        </div>
        <a class="button button-primary" href="{{ route('vendor.customers.create') }}">إضافة عميل</a>
    </section>

    <section class="card" style="margin-bottom: 20px;">
        <div class="card-body">
            <form class="filters" method="GET" action="{{ route('vendor.customers.index') }}">
                <div>
                    <label for="q">البحث</label>
                    <input id="q" name="q" value="{{ $search }}" placeholder="الكود، الاسم، المسؤول، البريد أو الهاتف">
                </div>
                <div>
                    <label for="status">الحالة</label>
                    <select id="status" name="status">
                        <option value="">كل الحالات</option>
                        <option value="active" @selected($status === 'active')>نشط</option>
                        <option value="suspended" @selected($status === 'suspended')>معلق</option>
                    </select>
                </div>
                <div class="actions">
                    <button class="button button-primary" type="submit">تطبيق</button>
                    <a class="button button-secondary" href="{{ route('vendor.customers.index') }}">إعادة ضبط</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>كود العميل</th><th>العميل</th><th>الحالة</th><th>عدد الرخص</th><th>آخر نشاط</th><th>آخر تحديث</th><th></th></tr></thead>
                <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td><strong>{{ $customer->customer_code }}</strong></td>
                        <td>
                            <strong>{{ $customer->name }}</strong>
                            <div class="muted">{{ $customer->contact_name ?: 'لا يوجد مسؤول تواصل' }} @if ($customer->email) — {{ $customer->email }} @endif</div>
                        </td>
                        <td><span @class(['badge', 'badge-active' => $customer->status === 'active', 'badge-suspended' => $customer->status === 'suspended'])>{{ $customer->status === 'active' ? 'نشط' : 'معلق' }}</span></td>
                        <td>{{ $customer->licenses_count }}</td>
                        <td>{{ $customer->last_activity_at ? \Illuminate\Support\Carbon::parse($customer->last_activity_at)->format('Y-m-d H:i') : 'لا يوجد' }}</td>
                        <td>{{ $customer->updated_at->format('Y-m-d H:i') }}</td>
                        <td><div class="actions"><a class="button button-secondary" href="{{ route('vendor.customers.show', $customer) }}">عرض</a><a class="button button-secondary" href="{{ route('vendor.customers.edit', $customer) }}">تعديل</a></div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">لا توجد نتائج مطابقة.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($customers->hasPages())
            <nav class="pagination" aria-label="صفحات العملاء">
                @if ($customers->onFirstPage())<span class="muted">السابق</span>@else<a class="button button-secondary" href="{{ $customers->previousPageUrl() }}">السابق</a>@endif
                <span class="muted">صفحة {{ $customers->currentPage() }} من {{ $customers->lastPage() }}</span>
                @if ($customers->hasMorePages())<a class="button button-secondary" href="{{ $customers->nextPageUrl() }}">التالي</a>@else<span class="muted">التالي</span>@endif
            </nav>
        @endif
    </section>
@endsection
