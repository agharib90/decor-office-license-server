<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Database\Seeders\LicenseCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LicenseCatalogFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_product_modules_and_plans_are_seeded(): void
    {
        $this->seed(LicenseCatalogSeeder::class);

        $product = Product::query()->where('code', 'decor-office')->firstOrFail();

        $this->assertSame(10, $product->modules()->count());
        $this->assertSame(4, $product->plans()->count());
        $this->assertDatabaseHas('plans', ['product_id' => $product->id, 'code' => 'basic', 'default_max_users' => 3, 'is_custom' => false]);
        $this->assertDatabaseHas('plans', ['product_id' => $product->id, 'code' => 'professional', 'default_max_users' => 7, 'is_custom' => false]);
        $this->assertDatabaseHas('plans', ['product_id' => $product->id, 'code' => 'complete', 'default_max_users' => 15, 'is_custom' => false]);
        $this->assertDatabaseHas('plans', ['product_id' => $product->id, 'code' => 'custom', 'default_max_users' => 5, 'is_custom' => true]);
    }

    public function test_plan_module_mappings_match_the_official_packages(): void
    {
        $this->seed(LicenseCatalogSeeder::class);

        $this->assertSame(['clients', 'inventory', 'projects', 'reports', 'suppliers'], $this->planModuleCodes('basic'));
        $this->assertSame(['clients', 'inventory', 'office_finance', 'projects', 'reports', 'sales_finance', 'suppliers'], $this->planModuleCodes('professional'));
        $this->assertCount(10, $this->planModuleCodes('complete'));
        $this->assertSame([], $this->planModuleCodes('custom'));
    }

    public function test_module_dependencies_are_recorded(): void
    {
        $this->seed(LicenseCatalogSeeder::class);

        $this->assertSame(['clients'], $this->dependencyCodes('projects'));
        $this->assertSame(['clients'], $this->dependencyCodes('sales_finance'));
        $this->assertSame(['projects'], $this->dependencyCodes('workshops'));
        $this->assertSame(['projects'], $this->dependencyCodes('freelancers'));
        $this->assertSame([], $this->dependencyCodes('inventory'));
    }

    public function test_catalog_seeder_is_idempotent(): void
    {
        $this->seed(LicenseCatalogSeeder::class);
        $this->seed(LicenseCatalogSeeder::class);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('modules', 10);
        $this->assertDatabaseCount('plans', 4);
        $this->assertDatabaseCount('module_plan', 22);
        $this->assertDatabaseCount('module_dependencies', 4);
    }

    private function planModuleCodes(string $planCode): array
    {
        return Plan::query()->where('code', $planCode)->firstOrFail()
            ->modules()->orderBy('code')->pluck('code')->all();
    }

    private function dependencyCodes(string $moduleCode): array
    {
        return Module::query()->where('code', $moduleCode)->firstOrFail()
            ->dependencies()->orderBy('code')->pluck('code')->all();
    }
}
