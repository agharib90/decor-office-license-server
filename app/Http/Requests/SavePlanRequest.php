<?php

namespace App\Http\Requests;

use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        $product = $this->resolvedProduct();
        $plan = $this->resolvedPlan();

        return [
            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/',
                Rule::unique('plans', 'code')
                    ->where('product_id', $product->id)
                    ->ignore($plan),
            ],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'default_max_users' => [
                'required',
                'integer',
                'min:1',
                'max:1000000',
            ],
            'is_custom' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('modules', 'id')
                    ->where('product_id', $product->id),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = $this->resolvedProduct();

            $moduleIds = collect($this->input('module_ids', []))
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            if ($moduleIds->isEmpty()) {
                return;
            }

            $modules = Module::query()
                ->where('product_id', $product->id)
                ->whereIn('id', $moduleIds)
                ->with('dependencies:id,code,name_ar')
                ->get(['id', 'code', 'name_ar']);

            $missingDependencies = [];

            foreach ($modules as $module) {
                foreach ($module->dependencies as $dependency) {
                    if (! $moduleIds->contains($dependency->id)) {
                        $missingDependencies[$dependency->id] = sprintf(
                            '%s (%s)',
                            $dependency->name_ar,
                            $dependency->code,
                        );
                    }
                }
            }

            if ($missingDependencies !== []) {
                $validator->errors()->add(
                    'module_ids',
                    'يجب إضافة اعتماديات الوحدات المختارة إلى الخطة أيضًا: '
                    . implode('، ', $missingDependencies),
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $code = Str::of(trim((string) $this->input('code')))
            ->lower()
            ->replace(['-', ' '], '_')
            ->replaceMatches('/_+/', '_')
            ->trim('_')
            ->toString();

        $this->merge([
            'code' => $code,
            'name_ar' => trim((string) $this->input('name_ar')),
            'name_en' => $this->filled('name_en')
                ? trim((string) $this->input('name_en'))
                : null,
            'default_max_users' => $this->input('default_max_users'),
            'is_custom' => $this->boolean('is_custom'),
            'is_active' => $this->boolean('is_active'),
            'module_ids' => $this->input('module_ids', []),
        ]);
    }

    public function attributes(): array
    {
        return [
            'code' => 'كود الخطة',
            'name_ar' => 'اسم الخطة بالعربية',
            'name_en' => 'اسم الخطة بالإنجليزية',
            'default_max_users' => 'الحد الافتراضي للمستخدمين',
            'is_custom' => 'نوع الخطة',
            'is_active' => 'حالة الخطة',
            'module_ids' => 'وحدات الخطة',
            'module_ids.*' => 'الوحدة المختارة',
        ];
    }

    private function resolvedProduct(): Product
    {
        $product = $this->route('product');

        if ($product instanceof Product) {
            return $product;
        }

        $plan = $this->resolvedPlan();

        abort_unless($plan !== null, 404);

        return $plan->product;
    }

    private function resolvedPlan(): ?Plan
    {
        $plan = $this->route('plan');

        return $plan instanceof Plan ? $plan : null;
    }
}
