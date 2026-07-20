<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LicenseEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_customer_management(): void
    {
        $this->get(route('vendor.customers.index'))->assertRedirect(route('login'));
    }

    public function test_active_admin_can_open_customer_list(): void
    {
        $admin = $this->createAdmin();
        Customer::query()->create(['customer_code' => 'CUS-001', 'name' => 'شركة الاختبار', 'status' => Customer::STATUS_ACTIVE]);

        $this->actingAs($admin)->get(route('vendor.customers.index'))->assertOk()->assertSee('إدارة العملاء')->assertSee('CUS-001')->assertSee('شركة الاختبار');
    }

    public function test_customer_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->createAdmin();
        Customer::query()->create(['customer_code' => 'ACTIVE-001', 'name' => 'العميل النشط', 'status' => Customer::STATUS_ACTIVE]);
        Customer::query()->create(['customer_code' => 'STOP-001', 'name' => 'العميل المعلق', 'status' => Customer::STATUS_SUSPENDED]);

        $this->actingAs($admin)->get(route('vendor.customers.index', ['q' => 'STOP', 'status' => Customer::STATUS_SUSPENDED]))->assertOk()->assertSee('STOP-001')->assertDontSee('ACTIVE-001');
    }

    public function test_admin_can_create_customer_and_audit_event(): void
    {
        $admin = $this->createAdmin();
        $response = $this->actingAs($admin)->post(route('vendor.customers.store'), [
            'customer_code' => ' cus-100 ', 'name' => 'عميل جديد', 'contact_name' => 'أحمد علي',
            'email' => ' Customer@Example.COM ', 'phone' => '01000000000', 'status' => Customer::STATUS_ACTIVE,
        ]);

        $customer = Customer::query()->where('customer_code', 'CUS-100')->firstOrFail();
        $response->assertRedirect(route('vendor.customers.show', $customer));
        $this->assertSame('customer@example.com', $customer->email);
        $this->assertDatabaseHas('license_events', [
            'customer_id' => $customer->id, 'actor_id' => $admin->id, 'event_type' => 'customer.created',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS, 'source' => LicenseEvent::SOURCE_PORTAL,
        ]);
    }

    public function test_customer_code_must_be_unique(): void
    {
        $admin = $this->createAdmin();
        Customer::query()->create(['customer_code' => 'CUS-200', 'name' => 'العميل الأول', 'status' => Customer::STATUS_ACTIVE]);

        $this->actingAs($admin)->from(route('vendor.customers.create'))->post(route('vendor.customers.store'), [
            'customer_code' => 'CUS-200', 'name' => 'العميل الثاني', 'status' => Customer::STATUS_ACTIVE,
        ])->assertRedirect(route('vendor.customers.create'))->assertSessionHasErrors('customer_code');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_admin_can_update_and_suspend_customer_with_audit(): void
    {
        $admin = $this->createAdmin();
        $customer = Customer::query()->create(['customer_code' => 'CUS-300', 'name' => 'قبل التعديل', 'status' => Customer::STATUS_ACTIVE]);

        $this->actingAs($admin)->put(route('vendor.customers.update', $customer), [
            'customer_code' => 'CUS-300', 'name' => 'بعد التعديل', 'status' => Customer::STATUS_SUSPENDED,
        ])->assertRedirect(route('vendor.customers.show', $customer));

        $customer->refresh();
        $this->assertSame('بعد التعديل', $customer->name);
        $this->assertSame(Customer::STATUS_SUSPENDED, $customer->status);
        $this->assertDatabaseHas('license_events', ['customer_id' => $customer->id, 'actor_id' => $admin->id, 'event_type' => 'customer.suspended']);
    }

    public function test_customer_show_page_displays_details_and_activity(): void
    {
        $admin = $this->createAdmin();
        $customer = Customer::query()->create(['customer_code' => 'CUS-400', 'name' => 'عميل التفاصيل', 'email' => 'details@example.com', 'status' => Customer::STATUS_ACTIVE]);
        $customer->events()->create(['actor_id' => $admin->id, 'event_type' => 'customer.created', 'outcome' => LicenseEvent::OUTCOME_SUCCESS, 'source' => LicenseEvent::SOURCE_PORTAL, 'message' => 'تم إنشاء العميل.', 'occurred_at' => now()]);

        $this->actingAs($admin)->get(route('vendor.customers.show', $customer))->assertOk()->assertSee('CUS-400')->assertSee('details@example.com')->assertSee('تم إنشاء العميل.');
    }

    public function test_unsupported_role_is_removed_from_vendor_portal(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $this->actingAs($viewer)->get(route('vendor.customers.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_customer_delete_route_is_not_available(): void
    {
        $admin = $this->createAdmin();
        $customer = Customer::query()->create(['customer_code' => 'CUS-500', 'name' => 'عميل بدون حذف', 'status' => Customer::STATUS_ACTIVE]);
        $this->actingAs($admin)->delete('/vendor/customers/' . $customer->id)->assertMethodNotAllowed();
        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
    }

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    }
}
