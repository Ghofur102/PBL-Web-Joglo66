<?php

namespace Tests\Feature\Danil;

use App\Enums\UserRole;
use App\Models\User;
use Tests\TestCase;
use Tests\Unit\Services\Concerns\UsesIsolatedSqliteDatabase;

class DanilWebIntegrationTest extends TestCase
{
    use UsesIsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpIsolatedSqliteDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedSqliteDatabase();
        parent::tearDown();
    }

    public function test_web_root_redirects_to_tenant_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('tenant.booking.dashboard'));
    }

    public function test_web_login_displays_login_form(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertViewIs('tenant.auth.login');
    }

    public function test_web_login_action_authenticates_tenant(): void
    {
        $tenant = User::query()->create([
            'name' => 'Danil Tenant',
            'email' => 'danil-login@example.test',
            'password' => 'password123',
            'role' => UserRole::TENANT->value,
        ]);

        $response = $this->post('/login', [
            'email' => $tenant->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('success', 'Login berhasil!');
        $this->assertAuthenticatedAs($tenant);
    }

    public function test_web_register_displays_registration_form(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        $response->assertViewIs('tenant.auth.register');
    }

    public function test_web_register_action_creates_tenant_and_logs_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Tenant Baru',
            'email' => 'tenant-baru@example.test',
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('success', 'Registrasi berhasil! Selamat datang.');
        $this->assertDatabaseHas('users', [
            'email' => 'tenant-baru@example.test',
            'role' => UserRole::TENANT->value,
        ]);
        $this->assertAuthenticated();
    }

    public function test_web_logout_logs_out_authenticated_tenant(): void
    {
        $tenant = User::query()->create([
            'name' => 'Danil Logout',
            'email' => 'danil-logout@example.test',
            'password' => 'password123',
            'role' => UserRole::TENANT->value,
        ]);

        $response = $this->actingAs($tenant)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success', 'Logout berhasil');
        $this->assertGuest();
    }
}
