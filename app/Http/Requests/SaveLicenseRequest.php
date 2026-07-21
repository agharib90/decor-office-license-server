<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\License;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        /** @var License|null $license */
        $license = $this->route('license');
        $productId = $this->integer('product_id');
        $currentModuleIds = $license?->modules()->pluck('modules.id')->all() ?? [];

        return [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(function ($query) use ($license): void {
                    $query->where('status', Customer::STATUS_ACTIVE);

                    if ($license !== null) {
                        $query->orWhere('id', $license->customer_id);
                    }
                }),
            ],
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(function ($query) use ($license): void {
                    $query->where('is_active', true);

                    if ($license !== null) {
                        $query->orWhere('id', $license->product_id);
                    }
                }),
            ],
            'plan_id' => [
                'required',
                'integer',
                Rule::exists('plans', 'id')
                    ->where('product_id', $productId)
                    ->where(function ($query) use ($license): void {
                        $query->where('is_active', true);

                        if ($license !== null) {
                            $query->orWhere('id', $license->plan_id);
                        }
                    }),
            ],
            'license_model' => [
                'required',
                Rule::in([License::MODEL_SUBSCRIPTION, License::MODEL_PERPETUAL]),
            ],
            'status' => [
                'required',
                Rule::in([
                    License::STATUS_TRIAL,
                    License::STATUS_ACTIVE,
                    License::STATUS_GRACE,
                    License::STATUS_READ_ONLY,
                    License::STATUS_SUSPENDED,
                    License::STATUS_EXPIRED,
                ]),
            ],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['required', 'date'],
            'expires_at' => [
                Rule::requiredIf(fn (): bool => $this->input('license_model') === License::MODEL_SUBSCRIPTION),
                'nullable',
                'date',
                'after:starts_at',
            ],
            'grace_ends_at' => [
                Rule::requiredIf(fn (): bool => $this->input('status') === License::STATUS_GRACE),
                'nullable',
                'date',
                'after:starts_at',
            ],
            'maintenance_expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'version_entitlement' => ['nullable', 'string', 'max:80'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('modules', 'id')
                    ->where('product_id', $productId)
                    ->where(function ($query) use ($currentModuleIds): void {
                        $query->where('is_active', true);

                        if ($currentModuleIds !== []) {
                            $query->orWhereIn('id', $currentModuleIds);
                        }
                    }),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'max_users' => $this->filled('max_users') ? $this->input('max_users') : null,
            'version_entitlement' => $this->filled('version_entitlement')
                ? trim((string) $this->input('version_entitlement'))
                : null,
            'expires_at' => $this->filled('expires_at') ? $this->input('expires_at') : null,
            'grace_ends_at' => $this->filled('grace_ends_at') ? $this->input('grace_ends_at') : null,
            'maintenance_expires_at' => $this->filled('maintenance_expires_at')
                ? $this->input('maintenance_expires_at')
                : null,
            'module_ids' => $this->input('module_ids', []),
        ]);
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'العميل',
            'product_id' => 'المنتج',
            'plan_id' => 'الخطة',
            'license_model' => 'نموذج الترخيص',
            'status' => 'حالة الترخيص',
            'max_users' => 'الحد الأقصى للمستخدمين',
            'starts_at' => 'تاريخ البداية',
            'expires_at' => 'تاريخ الانتهاء',
            'grace_ends_at' => 'نهاية فترة السماح',
            'maintenance_expires_at' => 'انتهاء الصيانة',
            'version_entitlement' => 'استحقاق الإصدار',
            'module_ids' => 'الوحدات',
            'module_ids.*' => 'الوحدة المحددة',
        ];
    }
}
