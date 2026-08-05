<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'بوابة إدارة التراخيص') | Decor Office License Server</title>
    <style>
        :root { color-scheme: light; font-family: Tahoma, Arial, sans-serif; background: #f5f7fa; color: #18212f; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f5f7fa; }
        a { color: inherit; text-decoration: none; }
        header { background: #111827; color: #fff; }
        .header-inner { width: min(1240px, calc(100% - 40px)); min-height: 74px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
        .brand strong { display: block; font-size: 18px; }
        .brand span, .account small { display: block; margin-top: 3px; color: #a9b4c5; font-size: 12px; }
        .header-actions, .account, nav { display: flex; align-items: center; gap: 14px; }
        nav a { padding: 10px 12px; border-radius: 10px; color: #cbd5e1; font-size: 14px; }
        nav a:hover, nav a.active { background: #1f2937; color: #fff; }
        button, .button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 40px; border: 1px solid transparent; border-radius: 10px; padding: 9px 15px; font: inherit; font-weight: 700; cursor: pointer; }
        .button-primary { background: #1d4ed8; color: #fff; }
        .button-primary:hover { background: #1e40af; }
        .button-secondary { border-color: #d9e0e8; background: #fff; color: #344054; }
        .logout-button { border-color: #475569; background: transparent; color: #fff; }
        main { width: min(1240px, calc(100% - 40px)); margin: 34px auto 60px; }
        .page-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; margin-bottom: 22px; }
        .page-heading h1 { margin: 0; font-size: 28px; }
        .page-heading p { margin: 8px 0 0; color: #667085; line-height: 1.7; }
        .card { border: 1px solid #e2e8f0; border-radius: 18px; background: #fff; box-shadow: 0 14px 36px rgba(15, 23, 42, .05); }
        .card-body { padding: 24px; }
        .grid { display: grid; gap: 18px; }
        .grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .stat { padding: 20px; }
        .stat span { display: block; color: #667085; font-size: 13px; }
        .stat strong { display: block; margin-top: 8px; font-size: 24px; }
        .flash, .errors { margin-bottom: 20px; padding: 14px 16px; border-radius: 12px; line-height: 1.7; }
        .flash { border: 1px solid #abefc6; background: #ecfdf3; color: #067647; }
        .errors { border: 1px solid #fecaca; background: #fef2f2; color: #b42318; }
        .filters { display: grid; grid-template-columns: minmax(240px, 1fr) 210px auto; gap: 12px; align-items: end; }
        label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 700; color: #344054; }
        input, select, textarea { width: 100%; border: 1px solid #d6dce5; border-radius: 10px; padding: 11px 12px; background: #fff; color: #18212f; font: inherit; outline: none; }
        input:focus, select:focus, textarea:focus { border-color: #2563eb; box-shadow: 0 0 0 4px rgba(37, 99, 235, .10); }
        textarea { min-height: 110px; resize: vertical; }
        .field { margin-bottom: 18px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 14px 16px; border-bottom: 1px solid #edf0f4; text-align: right; vertical-align: top; }
        th { background: #f8fafc; color: #475467; font-size: 12px; white-space: nowrap; }
        td { font-size: 14px; }
        tbody tr:last-child td { border-bottom: 0; }
        .muted { color: #667085; font-size: 13px; }
        .badge { display: inline-flex; align-items: center; border-radius: 999px; padding: 5px 10px; font-size: 12px; font-weight: 700; }
        .badge-active { background: #ecfdf3; color: #067647; }
        .badge-suspended { background: #fef3f2; color: #b42318; }
        .badge-trial { background: #eff6ff; color: #1d4ed8; }
        .badge-grace { background: #fffaeb; color: #b54708; }
        .badge-read-only { background: #f4f3ff; color: #5925dc; }
        .badge-expired { background: #f2f4f7; color: #475467; }
        .code { direction: ltr; unicode-bidi: plaintext; font-family: Consolas, monospace; font-size: 12px; overflow-wrap: anywhere; }
        .notice { margin-bottom: 20px; padding: 14px 16px; border: 1px solid #fedf89; border-radius: 12px; background: #fffaeb; color: #93370d; line-height: 1.7; }
        .checkbox-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .checkbox-item { display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; cursor: pointer; }
        .checkbox-item input { width: auto; margin-top: 3px; }
        .checkbox-item span { display: grid; gap: 4px; }
        .checkbox-item small { color: #667085; }
        .actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .empty { padding: 40px 20px; color: #667085; text-align: center; }
        .pagination { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 18px 20px; border-top: 1px solid #edf0f4; }
        .details-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .details-list dt { margin-bottom: 6px; color: #667085; font-size: 12px; }
        .details-list dd { margin: 0; white-space: pre-wrap; }
        .timeline { display: grid; gap: 12px; }
        .timeline-item { padding: 14px 16px; border: 1px solid #e8edf3; border-radius: 12px; }
        .timeline-item strong { display: block; margin-bottom: 5px; }
        .section-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 0 0 16px; }
        .section-heading h2 { margin: 0; font-size: 19px; }
        @media (max-width: 900px) {
            .header-inner { align-items: flex-start; flex-direction: column; padding: 16px 0; }
            .header-actions { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .grid-4, .grid-3, .grid-2, .details-list, .checkbox-grid { grid-template-columns: 1fr; }
            .filters { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .page-heading { flex-direction: column; }
            .page-heading .button { width: 100%; }
            .header-inner, main { width: min(100% - 24px, 1240px); }
            nav { width: 100%; overflow-x: auto; }
        }
    </style>
    @stack('styles')
</head>
<body>
<header>
    <div class="header-inner">
        <a class="brand" href="{{ route('vendor.dashboard') }}">
            <strong>Decor Office License Server</strong>
            <span>Vendor Portal</span>
        </a>
        <div class="header-actions">
            <nav aria-label="القائمة الرئيسية">
                <a href="{{ route('vendor.dashboard') }}" @class(['active' => request()->routeIs('vendor.dashboard')])>لوحة التحكم</a>
                <a href="{{ route('vendor.customers.index') }}" @class(['active' => request()->routeIs('vendor.customers.*')])>العملاء</a>
                <a href="{{ route('vendor.licenses.index') }}" @class(['active' => request()->routeIs('vendor.licenses.*')])>التراخيص</a>
                @if (auth()->user()->hasVendorPermission(\App\Models\User::PERMISSION_TRANSFER_REVIEW))
                    <a href="{{ route('vendor.transfers.index') }}" @class(['active' => request()->routeIs('vendor.transfers.*')])>Transfers</a>
                @endif
                <a href="{{ route('vendor.catalog.products.index') }}" @class(['active' => request()->routeIs('vendor.catalog.*')])>الكتالوج</a>
            </nav>
            <div class="account">
                <div>
                    <strong>{{ auth()->user()->name }}</strong>
                    <small>{{ auth()->user()->isSuperAdmin() ? 'مدير رئيسي' : 'مدير' }}</small>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout-button" type="submit">تسجيل الخروج</button>
                </form>
            </div>
        </div>
    </div>
</header>
<main>
    @if (session('success'))
        <div class="flash" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
