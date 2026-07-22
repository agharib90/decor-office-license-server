<div class="notice">
    المنتج: <strong>{{ $product->name_ar }}</strong>
    <span class="code">({{ $product->code }})</span>
</div>

<div class="grid grid-2">
    <div class="field">
        <label for="code">كود الوحدة *</label>
        <input
            id="code"
            name="code"
            value="{{ old('code', $module?->code) }}"
            maxlength="80"
            placeholder="مثال: sales_finance"
            required
        >
        <div class="muted" style="margin-top: 6px;">يُحفظ بحروف إنجليزية صغيرة وشرطة سفلية.</div>
    </div>

    <div class="field">
        <label for="sort_order">الترتيب *</label>
        <input
            id="sort_order"
            name="sort_order"
            type="number"
            min="0"
            max="1000000"
            value="{{ old('sort_order', $module?->sort_order ?? 0) }}"
            required
        >
    </div>

    <div class="field">
        <label for="name_ar">اسم الوحدة بالعربية *</label>
        <input
            id="name_ar"
            name="name_ar"
            value="{{ old('name_ar', $module?->name_ar) }}"
            maxlength="255"
            required
        >
    </div>

    <div class="field">
        <label for="name_en">اسم الوحدة بالإنجليزية</label>
        <input
            id="name_en"
            name="name_en"
            value="{{ old('name_en', $module?->name_en) }}"
            maxlength="255"
            dir="ltr"
        >
    </div>

    <div class="field">
        <label for="is_active">الحالة *</label>
        <select id="is_active" name="is_active" required>
            <option value="1" @selected((string) old('is_active', (int) ($module?->is_active ?? true)) === '1')>نشطة</option>
            <option value="0" @selected((string) old('is_active', (int) ($module?->is_active ?? true)) === '0')>غير نشطة</option>
        </select>
    </div>
</div>

<div class="field">
    <label>اعتماديات الوحدة</label>
    <div class="muted" style="margin-bottom: 10px;">
        اختر الوحدات التي يجب أن تكون متاحة قبل تفعيل هذه الوحدة. يمنع النظام الاعتماد على النفس والدوائر المغلقة.
    </div>

    @php
        $checkedDependencyIds = collect(old('dependency_ids', $selectedDependencyIds ?? []))
            ->map(fn ($id) => (int) $id)
            ->all();
    @endphp

    @if ($dependencyOptions->isEmpty())
        <div class="empty">لا توجد وحدات أخرى يمكن الاعتماد عليها.</div>
    @else
        <div class="checkbox-grid">
            @foreach ($dependencyOptions as $dependency)
                <label class="checkbox-item">
                    <input
                        type="checkbox"
                        name="dependency_ids[]"
                        value="{{ $dependency->id }}"
                        @checked(in_array($dependency->id, $checkedDependencyIds, true))
                    >
                    <span>
                        <strong>{{ $dependency->name_ar }}</strong>
                        <small>
                            <span class="code">{{ $dependency->code }}</span>
                            — {{ $dependency->is_active ? 'نشطة' : 'غير نشطة' }}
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
