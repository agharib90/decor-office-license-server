<div class="grid grid-2">
    <div class="field"><label for="customer_code">كود العميل *</label><input id="customer_code" name="customer_code" value="{{ old('customer_code', $customer?->customer_code) }}" maxlength="40" required></div>
    <div class="field"><label for="name">اسم العميل *</label><input id="name" name="name" value="{{ old('name', $customer?->name) }}" maxlength="255" required></div>
    <div class="field"><label for="contact_name">مسؤول التواصل</label><input id="contact_name" name="contact_name" value="{{ old('contact_name', $customer?->contact_name) }}" maxlength="255"></div>
    <div class="field"><label for="status">الحالة *</label><select id="status" name="status" required><option value="active" @selected(old('status', $customer?->status ?? 'active') === 'active')>نشط</option><option value="suspended" @selected(old('status', $customer?->status) === 'suspended')>معلق</option></select></div>
    <div class="field"><label for="email">البريد الإلكتروني</label><input id="email" name="email" type="email" value="{{ old('email', $customer?->email) }}" maxlength="255"></div>
    <div class="field"><label for="tax_number">الرقم الضريبي</label><input id="tax_number" name="tax_number" value="{{ old('tax_number', $customer?->tax_number) }}" maxlength="80"></div>
    <div class="field"><label for="phone">رقم الهاتف</label><input id="phone" name="phone" value="{{ old('phone', $customer?->phone) }}" maxlength="40"></div>
    <div class="field"><label for="alternate_phone">رقم الهاتف البديل</label><input id="alternate_phone" name="alternate_phone" value="{{ old('alternate_phone', $customer?->alternate_phone) }}" maxlength="40"></div>
</div>
<div class="field"><label for="address">العنوان</label><textarea id="address" name="address">{{ old('address', $customer?->address) }}</textarea></div>
<div class="field"><label for="notes">ملاحظات</label><textarea id="notes" name="notes">{{ old('notes', $customer?->notes) }}</textarea></div>
<div class="actions"><button class="button button-primary" type="submit">{{ $submitLabel }}</button><a class="button button-secondary" href="{{ $cancelUrl }}">إلغاء</a></div>
