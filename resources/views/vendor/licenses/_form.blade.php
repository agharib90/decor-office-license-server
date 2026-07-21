@php
    $selectedModuleIds = collect(old('module_ids', $license ? $license->modules->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all();
    $selectedProductId = (string) old('product_id', $license?->product_id);
    $selectedPlanId = (string) old('plan_id', $license?->plan_id);
    $selectedModel = old('license_model', $license?->license_model ?? 'subscription');
    $selectedStatus = old('status', $license?->status ?? 'trial');
    $canSubmit = $customers->isNotEmpty() && $products->isNotEmpty() && $plans->isNotEmpty();
@endphp

@if (! $canSubmit)
    <div class="notice">لا يمكن إنشاء ترخيص قبل وجود عميل نشط ومنتج نشط وخطة نشطة. إدارة كتالوج المنتجات والخطط ستكون المرحلة التالية.</div>
@endif

<div class="grid grid-2">
    <div class="field"><label for="customer_id">العميل *</label><select id="customer_id" name="customer_id" required><option value="">اختر العميل</option>@foreach ($customers as $customerOption)<option value="{{ $customerOption->id }}" @selected((string) old('customer_id', $license?->customer_id) === (string) $customerOption->id)>{{ $customerOption->name }} ({{ $customerOption->customer_code }}) @if ($customerOption->status !== 'active') — معلّق @endif</option>@endforeach</select></div>
    <div class="field"><label for="product_id">المنتج *</label><select id="product_id" name="product_id" required><option value="">اختر المنتج</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected($selectedProductId === (string) $product->id)>{{ $product->name_ar }} ({{ $product->code }}) @if (! $product->is_active) — غير نشط @endif</option>@endforeach</select></div>
    <div class="field"><label for="plan_id">الخطة *</label><select id="plan_id" name="plan_id" required><option value="">اختر الخطة</option>@foreach ($plans as $plan)<option value="{{ $plan->id }}" data-product-id="{{ $plan->product_id }}" data-default-max-users="{{ $plan->default_max_users }}" data-module-ids='@json($plan->modules->pluck("id")->values())' @selected($selectedPlanId === (string) $plan->id)>{{ $plan->name_ar }} ({{ $plan->code }}) @if (! $plan->is_active) — غير نشطة @endif</option>@endforeach</select></div>
    <div class="field"><label for="license_model">نموذج الترخيص *</label><select id="license_model" name="license_model" required>@foreach ($modelLabels as $value => $label)<option value="{{ $value }}" @selected($selectedModel === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><label for="status">الحالة *</label><select id="status" name="status" required>@foreach ($statusLabels as $value => $label)<option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><label for="max_users">الحد الأقصى للمستخدمين</label><input id="max_users" name="max_users" type="number" min="1" max="1000000" value="{{ old('max_users', $license?->max_users) }}"></div>
    <div class="field"><label for="starts_at">تاريخ البداية *</label><input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $license?->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i')) }}" required></div>
    <div class="field" id="expires-field"><label for="expires_at">تاريخ الانتهاء *</label><input id="expires_at" name="expires_at" type="datetime-local" value="{{ old('expires_at', $license?->expires_at?->format('Y-m-d\TH:i')) }}"></div>
    <div class="field" id="grace-field"><label for="grace_ends_at">نهاية فترة السماح *</label><input id="grace_ends_at" name="grace_ends_at" type="datetime-local" value="{{ old('grace_ends_at', $license?->grace_ends_at?->format('Y-m-d\TH:i')) }}"></div>
    <div class="field"><label for="maintenance_expires_at">انتهاء الصيانة</label><input id="maintenance_expires_at" name="maintenance_expires_at" type="datetime-local" value="{{ old('maintenance_expires_at', $license?->maintenance_expires_at?->format('Y-m-d\TH:i')) }}"></div>
    <div class="field"><label for="version_entitlement">استحقاق الإصدار</label><input id="version_entitlement" name="version_entitlement" value="{{ old('version_entitlement', $license?->version_entitlement) }}" maxlength="80" placeholder="مثال: 2026.x"></div>
</div>

<div class="field">
    <label>الوحدات المفعّلة</label>
    <div class="checkbox-grid" id="module-grid">
        @forelse ($modules as $module)
            <label class="checkbox-item" data-product-id="{{ $module->product_id }}"><input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked(in_array($module->id, $selectedModuleIds, true))><span><strong>{{ $module->name_ar }}</strong><small>{{ $module->code }} @if (! $module->is_active) — غير نشطة @endif</small></span></label>
        @empty
            <div class="muted">لا توجد وحدات معرفة.</div>
        @endforelse
    </div>
</div>

<div class="actions"><button class="button button-primary" type="submit" @disabled(! $canSubmit)>{{ $submitLabel }}</button><a class="button button-secondary" href="{{ $cancelUrl }}">إلغاء</a></div>

<script>
(() => {
    const productSelect = document.getElementById('product_id');
    const planSelect = document.getElementById('plan_id');
    const modelSelect = document.getElementById('license_model');
    const statusSelect = document.getElementById('status');
    const maxUsersInput = document.getElementById('max_users');
    const expiresField = document.getElementById('expires-field');
    const expiresInput = document.getElementById('expires_at');
    const graceField = document.getElementById('grace-field');
    const graceInput = document.getElementById('grace_ends_at');
    const moduleItems = Array.from(document.querySelectorAll('.checkbox-item'));
    let moduleSelectionTouched = @json(old('module_ids') !== null || $license !== null);

    const visiblePlans = () => Array.from(planSelect.options).filter(option => option.value !== '' && option.dataset.productId === productSelect.value);
    const filterPlans = () => {
        Array.from(planSelect.options).forEach(option => {
            if (option.value === '') return;
            const visible = option.dataset.productId === productSelect.value;
            option.hidden = !visible;
            option.disabled = !visible;
        });
        if (planSelect.selectedOptions[0]?.disabled) planSelect.value = '';
        if (!planSelect.value && visiblePlans().length === 1) planSelect.value = visiblePlans()[0].value;
    };
    const filterModules = () => {
        moduleItems.forEach(item => {
            const visible = item.dataset.productId === productSelect.value;
            item.hidden = !visible;
            const checkbox = item.querySelector('input[type="checkbox"]');
            checkbox.disabled = !visible;
            if (!visible) checkbox.checked = false;
        });
    };
    const applyPlanDefaults = () => {
        const option = planSelect.selectedOptions[0];
        if (!option || !option.value) return;
        if (!maxUsersInput.value && option.dataset.defaultMaxUsers) maxUsersInput.value = option.dataset.defaultMaxUsers;
        if (moduleSelectionTouched) return;
        const moduleIds = JSON.parse(option.dataset.moduleIds || '[]').map(String);
        moduleItems.forEach(item => {
            const checkbox = item.querySelector('input[type="checkbox"]');
            checkbox.checked = !checkbox.disabled && moduleIds.includes(checkbox.value);
        });
    };
    const updateConditionalFields = () => {
        const isSubscription = modelSelect.value === 'subscription';
        expiresField.hidden = !isSubscription;
        expiresInput.disabled = !isSubscription;
        expiresInput.required = isSubscription;
        const isGrace = statusSelect.value === 'grace';
        graceField.hidden = !isGrace;
        graceInput.disabled = !isGrace;
        graceInput.required = isGrace;
    };

    productSelect.addEventListener('change', () => { moduleSelectionTouched = false; filterPlans(); filterModules(); applyPlanDefaults(); });
    planSelect.addEventListener('change', applyPlanDefaults);
    modelSelect.addEventListener('change', updateConditionalFields);
    statusSelect.addEventListener('change', updateConditionalFields);
    moduleItems.forEach(item => item.querySelector('input[type="checkbox"]').addEventListener('change', () => { moduleSelectionTouched = true; }));
    filterPlans();
    filterModules();
    applyPlanDefaults();
    updateConditionalFields();
})();
</script>
