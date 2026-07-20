<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تسجيل الدخول | Decor Office License Server</title>
    <style>
        :root {
            color-scheme: light;
            font-family: Tahoma, Arial, sans-serif;
            background: #f3f5f8;
            color: #18212f;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: 24px;
            background:
                radial-gradient(circle at top right, rgba(36, 99, 235, .12), transparent 36%),
                #f3f5f8;
        }

        .card {
            width: min(100%, 430px);
            background: #fff;
            border: 1px solid #e5e9f0;
            border-radius: 20px;
            box-shadow: 0 24px 60px rgba(24, 33, 47, .10);
            padding: 34px;
        }

        .eyebrow {
            margin: 0 0 10px;
            color: #2563eb;
            font-size: 13px;
            font-weight: 700;
        }

        h1 {
            margin: 0;
            font-size: 28px;
        }

        .subtitle {
            margin: 10px 0 28px;
            color: #667085;
            line-height: 1.7;
        }

        label {
            display: block;
            margin: 0 0 8px;
            font-size: 14px;
            font-weight: 700;
        }

        input[type="email"],
        input[type="password"] {
            width: 100%;
            border: 1px solid #d6dce5;
            border-radius: 12px;
            padding: 13px 14px;
            font: inherit;
            outline: none;
            transition: .2s;
        }

        input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, .10);
        }

        .field {
            margin-bottom: 18px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0 22px;
            color: #475467;
            font-size: 14px;
        }

        .remember input {
            width: 16px;
            height: 16px;
        }

        button {
            width: 100%;
            border: 0;
            border-radius: 12px;
            padding: 14px;
            background: #1d4ed8;
            color: #fff;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        button:hover {
            background: #1e40af;
        }

        .errors {
            margin: 0 0 20px;
            padding: 12px 14px;
            border: 1px solid #fecaca;
            border-radius: 12px;
            background: #fef2f2;
            color: #b42318;
            font-size: 14px;
            line-height: 1.7;
        }

        .footer {
            margin: 22px 0 0;
            color: #98a2b3;
            font-size: 12px;
            text-align: center;
        }
    </style>
</head>
<body>
<main class="card">
    <p class="eyebrow">Decor Office</p>
    <h1>بوابة إدارة التراخيص</h1>
    <p class="subtitle">سجّل الدخول بحساب الإدارة المعتمد للوصول إلى لوحة البائع.</p>

    @if ($errors->any())
        <div class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div class="field">
            <label for="email">البريد الإلكتروني</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>

        <div class="field">
            <label for="password">كلمة المرور</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>

        <label class="remember">
            <input type="checkbox" name="remember" value="1">
            <span>تذكر تسجيل الدخول</span>
        </label>

        <button type="submit">دخول آمن</button>
    </form>

    <p class="footer">لا يوجد تسجيل عام للحسابات. إنشاء المسؤولين يتم من الخادم فقط.</p>
</main>
</body>
</html>
