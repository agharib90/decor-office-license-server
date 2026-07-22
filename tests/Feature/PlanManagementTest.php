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

class PlanManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_plan_management(): void
    {
        $product = $this->createProduct();

        $this->get(route('vendor.catalog.products.plans.index', $product))
            ->assertRedirect(route('login'));
    }

    public function test_active_admin_can_open_plan_list(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $plan = $this->createPlan($product, 'basic', 'الأساسية');

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.plans.index', $product))
            ->assertOk()
            ->assertSee('خطط ديكور أوفيس')
            ->assertSee($plan->code)
            ->assertSee($plan->name_ar);
    }

    public function test_plan_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $this->createPlan($product, 'basic', 'الأساسية', false, true);
        $this->createPlan($product, 'custom_archived', 'مخصصة مؤرشفة', true, false);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.plans.index', [
                'product' => $product,
                'q' => 'archived',
                'status' => 'inactive',
                'type' => 'custom',
            ]))
            ->assertOk()
            ->assertSee('custom_archived')
            ->assertDontSee('basic');
    }

    public function test_admin_can_create_plan_with_modules_and_audit(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();
        $clients = $this->createModule($product, 'clients', 'العملاء');
        $projects = $this->createModule($product, 'projects', 'المشروعات');
        $projects->dependencies()->sync([$clients->id]);

        $response = $this->actingAs($admin)
            ->post(
                route('vendor.catalog.products.plans.store', $product),
                [
                    'code' => ' Professional ',
                    'name_ar' => 'الاحترافية',
                    'name_en' => 'Professional',
                    'default_max_users' => 7,
                    'is_custom' => '0',
                    'is_active' => '1',
                    'module_ids' => [$clients->id, $projects->id],
                ],
            );

        $plan = Plan::query()
            ->where('product_id', $product->id)
            ->where('code', 'professional')
            ->firstOrFail();

        $response->assertRedirect(
            route('vendor.catalog.plans.show', $plan),
        );

        $this->assertSame(
            [$clients->id, $projects->id],
            $plan->modules()->orderBy('modules.id')->pluck('modules.id')->all(),
        );

        $event = LicenseEvent::query()
            ->where('event_type', 'plan.created')
            ->firstOrFail();

        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($product->id, $event->context['product_id']);
        $this->assertSame($plan->id, $event->context['plan_id']);
    }

    public function test_plan_code_is_unique_inside_each_product(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $otherProduct = Product::query()->create([
            'code' => 'other-product',
            'name_ar' => 'منتج آخر',
            'is_active' => true,
        ]);

        $this->createPlan($product, 'basic', 'الأساسية');
        $this->createPlan($otherProduct, 'basic', 'أساسية أخرى');

        $this->actingAs($admin)
            ->from(route('vendor.catalog.products.plans.create', $product))
            ->post(
                route('vendor.catalog.products.plans.store', $product),
                [
                    'code' => 'basic',
                    'name_ar' => 'نسخة مكررة',
                    'default_max_users' => 3,
                    'is_custom' => '0',
                    'is_active' => '1',
                ],
            )
            ->assertRedirect(
                route('vendor.catalog.products.plans.create', $product),
            )
            ->assertSessionHasErrors('code');

        $this->assertSame(
            1,
            Plan::query()
                ->where('product_id', $product->id)
                ->where('code', 'basic')
                ->count(),
        );
    }

    public function test_plan_modules_must_belong_to_the_same_product(): void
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
                route('vendor.catalog.products.plans.store', $product),
                [
                    'code' => 'basic',
                    'name_ar' => 'الأساسية',
                    'default_max_users' => 3,
                    'is_custom' => '0',
                    'is_active' => '1',
                    'module_ids' => [$foreignModule->id],
                ],
            )
            ->assertSessionHasErrors('module_ids.0');

        $this->assertDatabaseMissing('plans', [
            'product_id' => $product->id,
            'code' => 'basic',
        ]);
    }

    public function test_plan_must_include_dependencies_of_selected_modules(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $projects = $this->createModule($product, 'projects', 'المشروعات');
        $projects->dependencies()->sync([$clients->id]);

        $this->actingAs($admin)
            ->post(
                route('vendor.catalog.products.plans.store', $product),
                [
                    'code' => 'projects_only',
                    'name_ar' => 'المشروعات فقط',
                    'default_max_users' => 5,
                    'is_custom' => '0',
                    'is_active' => '1',
                    'module_ids' => [$projects->id],
                ],
            )
            ->assertSessionHasErrors('module_ids');

        $this->assertDatabaseMissing('plans', [
            'product_id' => $product->id,
            'code' => 'projects_only',
        ]);
    }

    public function test_admin_can_update_deactivate_and_sync_modules(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $reports = $this->createModule($product, 'reports', 'التقارير');
        $plan = $this->createPlan($product, 'basic', 'الأساسية');
        $plan->modules()->sync([$clients->id]);

        $this->actingAs($admin)
            ->put(route('vendor.catalog.plans.update', $plan), [
                'code' => 'basic',
                'name_ar' => 'الخطة الأساسية',
                'name_en' => 'Basic',
                'default_max_users' => 5,
                'is_custom' => '1',
                'is_active' => '0',
                'module_ids' => [$clients->id, $reports->id],
            ])
            ->assertRedirect(route('vendor.catalog.plans.show', $plan));

        $plan->refresh();

        $this->assertSame('الخطة الأساسية', $plan->name_ar);
        $this->assertSame(5, $plan->default_max_users);
        $this->assertTrue($plan->is_custom);
        $this->assertFalse($plan->is_active);
        $this->assertSame(
            [$clients->id, $reports->id],
            $plan->modules()->orderBy('modules.id')->pluck('modules.id')->all(),
        );

        $event = LicenseEvent::query()
            ->where('event_type', 'plan.deactivated')
            ->firstOrFail();

        $this->assertSame($plan->id, $event->context['plan_id']);
        $this->assertTrue($event->context['before']['is_active']);
        $this->assertFalse($event->context['after']['is_active']);
    }

    public function test_plan_show_page_displays_modules_and_activity(): void
    {
        $admin = $this->createAdmin();
        $product = $this->createProduct();

        $clients = $this->createModule($product, 'clients', 'العملاء');
        $plan = $this->createPlan($product, 'basic', 'الأساسية');
        $plan->modules()->sync([$clients->id]);

        LicenseEvent::query()->create([
            'actor_id' => $admin->id,
            'event_type' => 'plan.updated',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'تم تحديث الخطة.',
            'context' => [
                'product_id' => $product->id,
                'plan_id' => $plan->id,
            ],
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.plans.show', $plan))
            ->assertOk()
            ->assertSee('basic')
            ->assertSee('العملاء')
            ->assertSee('تم تحديث الخطة.');
    }

    public function test_plan_delete_route_is_not_registered(): void
    {
        $this->assertFalse(
            Route::has('vendor.catalog.plans.destroy'),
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
    ): Module {
        return Module::query()->create([
            'product_id' => $product->id,
            'code' => $code,
            'name_ar' => $nameAr,
            'name_en' => null,
            'sort_order' => 10,
            'is_active' => true,
        ]);
    }

    private function createPlan(
        Product $product,
        string $code,
        string $nameAr,
        bool $isCustom = false,
        bool $isActive = true,
    ): Plan {
        return Plan::query()->create([
            'product_id' => $product->id,
            'code' => $code,
            'name_ar' => $nameAr,
            'name_en' => null,
            'default_max_users' => 3,
            'is_custom' => $isCustom,
            'is_active' => $isActive,
        ]);
    }
}
