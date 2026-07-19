<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LicenseCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $product = Product::query()->updateOrCreate(
                ['code' => 'decor-office'],
                ['name_ar' => 'ديكور أوفيس', 'name_en' => 'Decor Office', 'is_active' => true],
            );

            $definitions = [
                'clients' => ['العملاء', 'Clients', 10, []],
                'projects' => ['المشروعات والمهام', 'Projects and Tasks', 20, ['clients']],
                'inventory' => ['المواد والمخزون', 'Materials and Inventory', 30, []],
                'suppliers' => ['الموردون', 'Suppliers', 40, []],
                'sales_finance' => ['عروض الأسعار والفواتير ومدفوعات العملاء', 'Sales Finance', 50, ['clients']],
                'office_finance' => ['الحسابات المالية ومصروفات المكتب', 'Office Finance', 60, []],
                'workforce' => ['الموظفون والحضور والرواتب', 'Workforce', 70, []],
                'workshops' => ['الورش والمقاولون', 'Workshops and Contractors', 80, ['projects']],
                'freelancers' => ['المستقلون', 'Freelancers', 90, ['projects']],
                'reports' => ['مركز التقارير', 'Report Center', 100, []],
            ];

            $modules = [];

            foreach ($definitions as $code => [$nameAr, $nameEn, $sortOrder]) {
                $modules[$code] = Module::query()->updateOrCreate(
                    ['product_id' => $product->id, 'code' => $code],
                    ['name_ar' => $nameAr, 'name_en' => $nameEn, 'sort_order' => $sortOrder, 'is_active' => true],
                );
            }

            foreach ($definitions as $code => [, , , $dependencies]) {
                $modules[$code]->dependencies()->sync(array_map(
                    static fn (string $dependency): int => $modules[$dependency]->id,
                    $dependencies,
                ));
            }

            $basic = ['clients', 'projects', 'inventory', 'suppliers', 'reports'];
            $professional = [...$basic, 'sales_finance', 'office_finance'];

            $plans = [
                'basic' => ['الأساسية', 'Basic', 3, false, $basic],
                'professional' => ['الاحترافية', 'Professional', 7, false, $professional],
                'complete' => ['الكاملة', 'Complete', 15, false, array_keys($definitions)],
                'custom' => ['المخصصة', 'Custom', 5, true, []],
            ];

            foreach ($plans as $code => [$nameAr, $nameEn, $maxUsers, $isCustom, $moduleCodes]) {
                $plan = Plan::query()->updateOrCreate(
                    ['product_id' => $product->id, 'code' => $code],
                    [
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        'default_max_users' => $maxUsers,
                        'is_custom' => $isCustom,
                        'is_active' => true,
                    ],
                );

                $plan->modules()->sync(array_map(
                    static fn (string $moduleCode): int => $modules[$moduleCode]->id,
                    $moduleCodes,
                ));
            }
        });
    }
}
