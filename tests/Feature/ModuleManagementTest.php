<?php

namespace Tests\Feature;

use App\Models\LicenseEvent;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModuleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_module_management(): void
    {
        $product = $this->createProduct();

        $this->get(route('vendor.catalog.products.modules.index', $product))
            ->assertRedirect(route('login'));
    }

    public function test_active_admin_can_open_module_list(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $module = $this->createModule($product, 'clients', 'العملاء');

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.modules.index', $product))
            ->assertOk()
            ->assertSee('وحدات ديكور أوفيس')
            ->assertSee($module->code)
            ->assertSee($module->name_ar);
    }

    public function test_module_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $this->createModule($product, 'clients', 'العملاء', true);
        $this->createModule(
            $product,
            'archived_reports',
            'تقارير مؤرشفة',
            false,
        );

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.modules.index', [
                'product' => $product,
                'q' => 'archived',
                'status' => 'inactive',
            ]))
            ->assertOk()
            ->assertSee('archived_reports')
            ->assertDontSee('clients');
    }

    public function test_admin_can_create_module_with_dependencies_and_audit(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $clients = $this->createModule($product, 'clients', 'العملاء');

        $response = $this->actingAs($admin)
            ->post(
                route('vendor.catalog.products.modules.store', $product),
                [
                    'code' => ' Sales Finance ',
                    'name_ar' => 'مالية المبيعات',
                    'name_en' => 'Sales Finance',
                    'sort_order' => 50,
                    'is_active' => '1',
                    'dependency_ids' => [$clients->id],
                ],
            );

        $module = Module::query()
            ->where('product_id', $product->id)
            ->where('code', 'sales_finance')
            ->firstOrFail();

        $response->assertRedirect(
            route('vendor.catalog.modules.show', $module),
        );

        $this->assertSame(
            [$clients->id],
            $module->dependencies()->pluck('modules.id')->all(),
        );

        $event = LicenseEvent::query()
            ->where('event_type', 'module.created')
            ->firstOrFail();

        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($product->id, $event->context['product_id']);
        $this->assertSame($module->id, $event->context['module_id']);
    }

    public function test_module_code_is_unique_inside_each_product(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $otherProduct = Product::query()->create([
            'code' => 'other-product',
            'name_ar' => 'منتج آخر',
            'is_active' => true,
        ]);

        $this->createModule($product, 'clients', 'العملاء');
        $this->createModule($otherProduct, 'clients', 'عملاء المنتج الآخر');

        $this->actingAs($admin)
            ->from(route('vendor.catalog.products.modules.create', $product))
            ->post(
                route('vendor.catalog.products.modules.store', $product),
                [
                    'code' => 'clients',
                    'name_ar' => 'نسخة مكررة',
                    'sort_order' => 20,
                    'is_active' => '1',
                ],
            )
            ->assertRedirect(
                route('vendor.catalog.products.modules.create', $product),
            )
            ->assertSessionHasErrors('code');

        $this->assertSame(
            1,
            Module::query()
                ->where('product_id', $product->id)
                ->where('code', 'clients')
                ->count(),
        );
    }

    public function test_dependency_must_belong_to_the_same_product(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $otherProduct = Product::query()->create([
            'code' => 'other-product',
            'name_ar' => 'منتج آخر',
            'is_active' => true,
        ]);

        $foreignModule = $this->createModule(
            $otherProduct,
            'foreign_module',
            'وحدة خارجية',
        );

        $this->actingAs($admin)
            ->post(
                route('vendor.catalog.products.modules.store', $product),
                [
                    'code' => 'reports',
                    'name_ar' => 'التقارير',
                    'sort_order' => 100,
                    'is_active' => '1',
                    'dependency_ids' => [$foreignModule->id],
                ],
            )
            ->assertSessionHasErrors('dependency_ids.0');

        $this->assertDatabaseMissing('modules', [
            'product_id' => $product->id,
            'code' => 'reports',
        ]);
    }

    public function test_module_cannot_depend_on_itself_or_create_a_cycle(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $projects = $this->createModule($product, 'projects', 'المشروعات');
        $projects->dependencies()->sync([$clients->id]);

        $this->actingAs($admin)
            ->put(route('vendor.catalog.modules.update', $clients), [
                'code' => 'clients',
                'name_ar' => 'العملاء',
                'sort_order' => 10,
                'is_active' => '1',
                'dependency_ids' => [$clients->id],
            ])
            ->assertSessionHasErrors('dependency_ids');

        $this->actingAs($admin)
            ->put(route('vendor.catalog.modules.update', $clients), [
                'code' => 'clients',
                'name_ar' => 'العملاء',
                'sort_order' => 10,
                'is_active' => '1',
                'dependency_ids' => [$projects->id],
            ])
            ->assertSessionHasErrors('dependency_ids');

        $this->assertSame(
            [],
            $clients->dependencies()->pluck('modules.id')->all(),
        );
    }

    public function test_admin_can_update_deactivate_and_sync_dependencies(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $reports = $this->createModule($product, 'reports', 'التقارير');
        $module = $this->createModule($product, 'projects', 'المشروعات');

        $module->dependencies()->sync([$clients->id]);

        $this->actingAs($admin)
            ->put(route('vendor.catalog.modules.update', $module), [
                'code' => 'projects',
                'name_ar' => 'المشروعات والمهام',
                'name_en' => 'Projects and Tasks',
                'sort_order' => 25,
                'is_active' => '0',
                'dependency_ids' => [$clients->id, $reports->id],
            ])
            ->assertRedirect(route('vendor.catalog.modules.show', $module));

        $module->refresh();

        $this->assertSame('المشروعات والمهام', $module->name_ar);
        $this->assertSame(25, $module->sort_order);
        $this->assertFalse($module->is_active);
        $this->assertSame(
            [$clients->id, $reports->id],
            $module->dependencies()
                ->orderBy('modules.id')
                ->pluck('modules.id')
                ->all(),
        );

        $event = LicenseEvent::query()
            ->where('event_type', 'module.deactivated')
            ->firstOrFail();

        $this->assertSame($module->id, $event->context['module_id']);
        $this->assertTrue($event->context['before']['is_active']);
        $this->assertFalse($event->context['after']['is_active']);
    }

    public function test_module_show_page_displays_relationships_and_activity(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $projects = $this->createModule($product, 'projects', 'المشروعات');
        $projects->dependencies()->sync([$clients->id]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'basic',
            'name_ar' => 'الأساسية',
            'default_max_users' => 3,
            'is_custom' => false,
            'is_active' => true,
        ]);
        $plan->modules()->sync([$projects->id]);

        LicenseEvent::query()->create([
            'actor_id' => $admin->id,
            'event_type' => 'module.updated',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'تم تحديث الوحدة.',
            'context' => [
                'product_id' => $product->id,
                'module_id' => $projects->id,
            ],
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.modules.show', $projects))
            ->assertOk()
            ->assertSee('projects')
            ->assertSee('العملاء')
            ->assertSee('الأساسية')
            ->assertSee('تم تحديث الوحدة.');
    }

    public function test_module_delete_route_is_not_registered(): void
    {
        $this->assertFalse(
            Route::has('vendor.catalog.modules.destroy'),
        );
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createProduct(): Product
    {
        return Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);
    }

    private function createModule(
        Product $product,
        string $code,
        string $nameAr,
        bool $isActive = true,
    ): Module {
        return Module::query()->create([
            'product_id' => $product->id,
            'code' => $code,
            'name_ar' => $nameAr,
            'name_en' => null,
            'sort_order' => 10,
            'is_active' => $isActive,
        ]);
    }
}
