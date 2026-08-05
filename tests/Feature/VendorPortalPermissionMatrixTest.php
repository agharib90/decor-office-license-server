<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class VendorPortalPermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_admin_does_not_inherit_sensitive_permissions_from_role(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'vendor_permissions' => [User::PERMISSION_LICENSE_VIEW],
        ]);

        $this->assertTrue($admin->hasVendorPermission(User::PERMISSION_LICENSE_VIEW));
        $this->assertFalse($admin->hasVendorPermission(User::PERMISSION_TRANSFER_APPROVE));
        $this->assertFalse($admin->hasVendorPermission(User::PERMISSION_LICENSE_REVOKE));
    }

    public function test_transfer_review_and_approval_routes_are_separately_guarded(): void
    {
        $review = Route::getRoutes()->getByName('vendor.transfers.show');
        $approve = Route::getRoutes()->getByName('vendor.transfers.approve');

        $this->assertContains('vendor.permission:transfer_review', $review->gatherMiddleware());
        $this->assertContains('vendor.permission:transfer_approve', $approve->gatherMiddleware());
        $this->assertNotContains('vendor.permission:transfer_approve', $review->gatherMiddleware());
    }

    public function test_system_admin_can_perform_all_declared_vendor_permissions(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
            'vendor_permissions' => [User::PERMISSION_SYSTEM_ADMIN],
        ]);

        foreach (User::vendorPermissionCatalog() as $permission) {
            $this->assertTrue($owner->hasVendorPermission($permission));
        }
    }
}
