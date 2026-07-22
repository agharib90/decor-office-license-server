<?php

namespace App\Http\Requests;

use App\Models\Module;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessVendorPortal() ?? false;
    }

    public function rules(): array
    {
        $product = $this->resolvedProduct();
        $module = $this->resolvedModule();

        return [
            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/',
                Rule::unique('modules', 'code')
                    ->where('product_id', $product->id)
                    ->ignore($module),
            ],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['required', 'boolean'],
            'dependency_ids' => ['nullable', 'array'],
            'dependency_ids.*' => [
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

            $module = $this->resolvedModule();

            if ($module === null) {
                return;
            }

            $dependencyIds = collect($this->input('dependency_ids', []))
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (in_array($module->id, $dependencyIds, true)) {
                $validator->errors()->add(
                    'dependency_ids',
                    'لا يمكن للوحدة أن تعتمد على نفسها.',
                );

                return;
            }

            if ($this->createsCircularDependency($module, $dependencyIds)) {
                $validator->errors()->add(
                    'dependency_ids',
                    'الاعتماديات المحددة تُنشئ دائرة اعتماد غير مسموح بها.',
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
            'sort_order' => $this->input('sort_order', 0),
            'is_active' => $this->boolean('is_active'),
            'dependency_ids' => $this->input('dependency_ids', []),
        ]);
    }

    public function attributes(): array
    {
        return [
            'code' => 'كود الوحدة',
            'name_ar' => 'اسم الوحدة بالعربية',
            'name_en' => 'اسم الوحدة بالإنجليزية',
            'sort_order' => 'ترتيب الوحدة',
            'is_active' => 'حالة الوحدة',
            'dependency_ids' => 'اعتماديات الوحدة',
            'dependency_ids.*' => 'الوحدة المعتمدة عليها',
        ];
    }

    private function resolvedProduct(): Product
    {
        $product = $this->route('product');

        if ($product instanceof Product) {
            return $product;
        }

        $module = $this->resolvedModule();

        abort_unless($module !== null, 404);

        return $module->product;
    }

    private function resolvedModule(): ?Module
    {
        $module = $this->route('module');

        return $module instanceof Module ? $module : null;
    }

    private function createsCircularDependency(
        Module $module,
        array $dependencyIds,
    ): bool {
        $graph = Module::query()
            ->where('product_id', $module->product_id)
            ->with('dependencies:id')
            ->get(['id'])
            ->mapWithKeys(fn (Module $item): array => [
                $item->id => $item->dependencies
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all(),
            ])
            ->all();

        $graph[$module->id] = $dependencyIds;

        $stack = $dependencyIds;
        $visited = [];

        while ($stack !== []) {
            $current = array_pop($stack);

            if ($current === $module->id) {
                return true;
            }

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            foreach ($graph[$current] ?? [] as $next) {
                $stack[] = $next;
            }
        }

        return false;
    }
}
