<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VendorPortalAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_login_page(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('بوابة إدارة التراخيص')
            ->assertSee('لا يوجد تسجيل عام للحسابات');
    }

    public function test_guest_is_redirected_to_login_from_vendor_dashboard(): void
    {
        $this->get(route('vendor.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_active_admin_can_login_and_last_login_is_recorded(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'password' => Hash::make('StrongPass!123'),
        ]);

        $response = $this->post(route('login'), [
            'email' => strtoupper($user->email),
            'password' => 'StrongPass!123',
        ]);

        $response->assertRedirect(route('vendor.dashboard'));
        $this->assertAuthenticatedAs($user);

        $user->refresh();

        $this->assertNotNull($user->last_login_at);
        $this->assertSame('127.0.0.1', $user->last_login_ip);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'password' => Hash::make('StrongPass!123'),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'WrongPass!123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_login(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
            'password' => Hash::make('StrongPass!123'),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'StrongPass!123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_unsupported_role_cannot_access_vendor_portal(): void
    {
        $user = User::factory()->create([
            'role' => 'viewer',
            'is_active' => true,
            'password' => Hash::make('StrongPass!123'),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'StrongPass!123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_public_registration_route_does_not_exist(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_vendor_admin_command_creates_super_admin(): void
    {
        $this->artisan('vendor-admin:create', [
            '--name' => 'Vendor Owner',
            '--email' => 'owner@example.com',
            '--password' => 'StrongPass!123',
            '--role' => User::ROLE_SUPER_ADMIN,
        ])->assertSuccessful();

        $user = User::query()
            ->where('email', 'owner@example.com')
            ->firstOrFail();

        $this->assertSame(User::ROLE_SUPER_ADMIN, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('StrongPass!123', $user->password));
    }
}
