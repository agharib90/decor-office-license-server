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

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_product_management(): void
    {
        $this->get(route('vendor.catalog.products.index'))
            ->assertRedirect(route('login'));
    }

    public function test_active_admin_can_open_product_list(): void
    {
        $admin = $this->createAdmin();

        Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.index'))
            ->assertOk()
            ->assertSee('إدارة المنتجات')
            ->assertSee('decor-office')
            ->assertSee('ديكور أوفيس');
    }

    public function test_product_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->createAdmin();

        Product::query()->create([
            'code' => 'enabled-product',
            'name_ar' => 'منتج نشط',
            'is_active' => true,
        ]);

        Product::query()->create([
            'code' => 'disabled-product',
            'name_ar' => 'منتج غير نشط',
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.index', [
                'q' => 'disabled',
                'status' => 'inactive',
            ]))
            ->assertOk()
            ->assertSee('disabled-product')
            ->assertDontSee('enabled-product');
    }

    public function test_admin_can_create_product_and_audit_event(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->post(route('vendor.catalog.products.store'), [
                'code' => ' New Product ',
                'name_ar' => 'منتج جديد',
                'name_en' => 'New Product',
                'is_active' => '1',
            ]);

        $product = Product::query()->where('code', 'new-product')->firstOrFail();

        $response->assertRedirect(
            route('vendor.catalog.products.show', $product),
        );

        $event = LicenseEvent::query()
            ->where('event_type', 'product.created')
            ->firstOrFail();

        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($product->id, $event->context['product_id']);
        $this->assertSame(
            LicenseEvent::SOURCE_PORTAL,
            $event->source,
        );
    }

    public function test_product_code_must_be_unique_after_normalization(): void
    {
        $admin = $this->createAdmin();

        Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'المنتج الأول',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('vendor.catalog.products.create'))
            ->post(route('vendor.catalog.products.store'), [
                'code' => 'Decor Office',
                'name_ar' => 'المنتج الثاني',
                'is_active' => '1',
            ])
            ->assertRedirect(route('vendor.catalog.products.create'))
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Product::query()->count());
    }

    public function test_admin_can_update_and_deactivate_product_with_audit(): void
    {
        $admin = $this->createAdmin();

        $product = Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('vendor.catalog.products.update', $product), [
                'code' => 'decor-office',
                'name_ar' => 'ديكور أوفيس المطور',
                'name_en' => 'Decor Office',
                'is_active' => '0',
            ])
            ->assertRedirect(
                route('vendor.catalog.products.show', $product),
            );

        $product->refresh();

        $this->assertSame('ديكور أوفيس المطور', $product->name_ar);
        $this->assertFalse($product->is_active);

        $event = LicenseEvent::query()
            ->where('event_type', 'product.deactivated')
            ->firstOrFail();

        $this->assertSame($product->id, $event->context['product_id']);
        $this->assertTrue($event->context['before']['is_active']);
        $this->assertFalse($event->context['after']['is_active']);
    }

    public function test_product_show_page_displays_modules_plans_and_activity(): void
    {
        $admin = $this->createAdmin();

        $product = Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);

        Module::query()->create([
            'product_id' => $product->id,
            'code' => 'clients',
            'name_ar' => 'العملاء',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'basic',
            'name_ar' => 'الأساسية',
            'default_max_users' => 3,
            'is_custom' => false,
            'is_active' => true,
        ]);

        LicenseEvent::query()->create([
            'actor_id' => $admin->id,
            'event_type' => 'product.updated',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'تم تحديث المنتج.',
            'context' => ['product_id' => $product->id],
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.catalog.products.show', $product))
            ->assertOk()
            ->assertSee('decor-office')
            ->assertSee('العملاء')
            ->assertSee('الأساسية')
            ->assertSee('تم تحديث المنتج.');
    }

    public function test_product_delete_route_is_not_registered(): void
    {
        $this->assertFalse(
            Route::has('vendor.catalog.products.destroy'),
        );
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }
}
