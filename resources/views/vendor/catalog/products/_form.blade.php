<div class="grid grid-2">
    <div class="field">
        <label for="code">كود المنتج *</label>
        <input
            id="code"
            name="code"
            value="{{ old('code', $product?->code) }}"
            maxlength="80"
            placeholder="مثال: decor-office"
            required
        >
        <div class="muted" style="margin-top: 6px;">يُحفظ بصيغة إنجليزية صغيرة وشرطات فقط.</div>
    </div>

    <div class="field">
        <label for="is_active">الحالة *</label>
        <select id="is_active" name="is_active" required>
            <option value="1" @selected((string) old('is_active', (int) ($product?->is_active ?? true)) === '1')>نشط</option>
            <option value="0" @selected((string) old('is_active', (int) ($product?->is_active ?? true)) === '0')>غير نشط</option>
        </select>
    </div>

    <div class="field">
        <label for="name_ar">اسم المنتج بالعربية *</label>
        <input
            id="name_ar"
            name="name_ar"
            value="{{ old('name_ar', $product?->name_ar) }}"
            maxlength="255"
            required
        >
    </div>

    <div class="field">
        <label for="name_en">اسم المنتج بالإنجليزية</label>
        <input
            id="name_en"
            name="name_en"
            value="{{ old('name_en', $product?->name_en) }}"
            maxlength="255"
            dir="ltr"
        >
    </div>
</div>

<div class="actions">
    <button class="button button-primary" type="submit">{{ $submitLabel }}</button>
    <a class="button button-secondary" href="{{ $cancelUrl }}">إلغاء</a>
</div>
