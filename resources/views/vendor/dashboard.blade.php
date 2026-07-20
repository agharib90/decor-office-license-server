<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة البائع | Decor Office License Server</title>
    <style>
        :root {
            font-family: Tahoma, Arial, sans-serif;
            background: #f5f7fa;
            color: #18212f;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
        }

        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 18px 32px;
            background: #111827;
            color: #fff;
        }

        .brand strong {
            display: block;
            font-size: 18px;
        }

        .brand span {
            color: #a9b4c5;
            font-size: 12px;
        }

        .account {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .account small {
            display: block;
            color: #cbd5e1;
        }

        button {
            border: 1px solid #475569;
            border-radius: 10px;
            padding: 9px 13px;
            background: transparent;
            color: #fff;
            cursor: pointer;
        }

        main {
            width: min(1180px, calc(100% - 40px));
            margin: 40px auto;
        }

        .hero {
            padding: 30px;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 18px 45px rgba(15, 23, 42, .06);
        }

        h1 {
            margin: 0 0 10px;
        }

        .hero p {
            margin: 0;
            color: #64748b;
            line-height: 1.7;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
            margin-top: 22px;
        }

        .module {
            min-height: 150px;
            padding: 22px;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #fff;
        }

        .module h2 {
            margin: 0 0 8px;
            font-size: 18px;
        }

        .module p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            margin-top: 18px;
            padding: 6px 10px;
            border-radius: 999px;
            background: #eef2ff;
            color: #3730a3;
            font-size: 12px;
            font-weight: 700;
        }

        @media (max-width: 640px) {
            header {
                align-items: flex-start;
                flex-direction: column;
                padding: 18px 20px;
            }

            .account {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
<header>
    <div class="brand">
        <strong>Decor Office License Server</strong>
        <span>Vendor Portal</span>
    </div>

    <div class="account">
        <div>
            <strong>{{ auth()->user()->name }}</strong>
            <small>{{ auth()->user()->isSuperAdmin() ? 'مدير رئيسي' : 'مدير' }}</small>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">تسجيل الخروج</button>
        </form>
    </div>
</header>

<main>
    <section class="hero">
        <h1>مرحبًا بك في لوحة إدارة التراخيص</h1>
        <p>تم تأمين بوابة البائع بنظام جلسات Laravel والتحقق من حالة الحساب ودوره قبل السماح بالوصول.</p>
    </section>

    <section class="grid" aria-label="وحدات النظام القادمة">
        <article class="module">
            <h2>العملاء</h2>
            <p>إنشاء العملاء وإدارة بيانات التواصل والحالة وعدد الرخص.</p>
            <span class="status">المرحلة التالية</span>
        </article>

        <article class="module">
            <h2>الرخص</h2>
            <p>إصدار الرخص والباقات والوحدات المفعلة وحدود المستخدمين.</p>
            <span class="status">قيد التخطيط</span>
        </article>

        <article class="module">
            <h2>التثبيتات</h2>
            <p>متابعة Installation ID والحالة وآخر اتصال وعمليات النقل والإلغاء.</p>
            <span class="status">قيد التخطيط</span>
        </article>

        <article class="module">
            <h2>سجل الأحداث</h2>
            <p>مراجعة عمليات الإصدار والتفعيل والـHeartbeat والتغييرات الإدارية.</p>
            <span class="status">قيد التخطيط</span>
        </article>
    </section>
</main>
</body>
</html>
