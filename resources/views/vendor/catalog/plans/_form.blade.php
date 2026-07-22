<div class="notice">
    المنتج: <strong>{{ $product->name_ar }}</strong>
    <span class="code">({{ $product->code }})</span>
</div>

<div class="grid grid-2">
    <div class="field">
        <label for="code">كود الخطة *</label>
        <input
            id="code"
            name="code"
            value="{{ old('code', $plan?->code) }}"
            maxlength="80"
            placeholder="مثال: professional"
            required
        >
        <div class="muted" style="margin-top: 6px;">يُحفظ بحروف إنجليزية صغيرة وشرطة سفلية.</div>
    </div>

    <div class="field">
        <label for="default_max_users">الحد الافتراضي للمستخدمين *</label>
        <input
            id="default_max_users"
            name="default_max_users"
            type="number"
            min="1"
            max="1000000"
            value="{{ old('default_max_users', $plan?->default_max_users ?? 1) }}"
            required
        >
    </div>

    <div class="field">
        <label for="name_ar">اسم الخطة بالعربية *</label>
        <input
            id="name_ar"
            name="name_ar"
            value="{{ old('name_ar', $plan?->name_ar) }}"
            maxlength="255"
            required
        >
    </div>

    <div class="field">
        <label for="name_en">اسم الخطة بالإنجليزية</label>
        <input
            id="name_en"
            name="name_en"
            value="{{ old('name_en', $plan?->name_en) }}"
            maxlength="255"
            dir="ltr"
        >
    </div>

    <div class="field">
        <label for="is_custom">نوع الخطة *</label>
        <select id="is_custom" name="is_custom" required>
            <option value="0" @selected((string) old('is_custom', (int) ($plan?->is_custom ?? false)) === '0')>خطة ثابتة</option>
            <option value="1" @selected((string) old('is_custom', (int) ($plan?->is_custom ?? false)) === '1')>خطة مخصصة</option>
        </select>
    </div>

    <div class="field">
        <label for="is_active">الحالة *</label>
        <select id="is_active" name="is_active" required>
            <option value="1" @selected((string) old('is_active', (int) ($plan?->is_active ?? true)) === '1')>نشطة</option>
            <option value="0" @selected((string) old('is_active', (int) ($plan?->is_active ?? true)) === '0')>غير نشطة</option>
        </select>
    </div>
</div>

<div class="field">
    <label>وحدات الخطة</label>
    <div class="muted" style="margin-bottom: 10px;">
        عند اختيار وحدة لها اعتماديات، يجب اختيار جميع اعتمادياتها ضمن الخطة.
    </div>

    @php
        $checkedModuleIds = collect(old('module_ids', $selectedModuleIds ?? []))
            ->map(fn ($id) => (int) $id)
            ->all();
    @endphp

    @if ($moduleOptions->isEmpty())
        <div class="empty">لا توجد وحدات مضافة إلى المنتج بعد.</div>
    @else
        <div class="checkbox-grid">
            @foreach ($moduleOptions as $moduleOption)
                <label class="checkbox-item">
                    <input
                        type="checkbox"
                        name="module_ids[]"
                        value="{{ $moduleOption->id }}"
                        @checked(in_array($moduleOption->id, $checkedModuleIds, true))
                    >
                    <span>
                        <strong>{{ $moduleOption->name_ar }}</strong>
                        <small>
                            <span class="code">{{ $moduleOption->code }}</span>
                            — {{ $moduleOption->is_active ? 'نشطة' : 'غير نشطة' }}
                        </small>
                    </span>
                </label>
            @endforeach
        </div>
    @endif
</div>

<div class="actions">
    <button class="button button-primary" type="submit">{{ $submitLabel }}</button>
    <a class="button button-secondary" href="{{ $cancelUrl }}">إلغاء</a>
</div>
