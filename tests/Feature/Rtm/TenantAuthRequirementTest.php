<?php

namespace Tests\Feature\Rtm;

use App\Enums\UserRole;
use App\Models\User;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

/**
 * Pengujian Berbasis RTM (FR-TNT-03 dan FR-TNT-23)
 */
class TenantAuthRequirementTest extends ServiceTestCase
{
    /**
     * FR-TNT-03 | TC-TNT-03.1 | Black Box (Laravel Feature Test)
     */
    public function test_tc_tnt_03_1_pengguna_login_dapat_logout(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-logout', 'Penyewa Uji');

        $response = $this->actingAs($tenant)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success', 'Logout berhasil');
        $this->assertGuest();

        $this->get(route('tenant.booking.dashboard'))->assertRedirect(route('login'));
    }

    /**
     * FR-TNT-03 | TC-TNT-03.2 | Black Box (Laravel Feature Test)
     */
    public function test_tc_tnt_03_2_pengguna_belum_login_ditolak_logout(): void
    {
        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /**
     * FR-TNT-23 | TC-TNT-23.1 | Black Box (Laravel Feature Test) - Negative Test
     */
    public function test_tc_tnt_23_1_login_website_ditolak_untuk_kredensial_tidak_valid_atau_akun_manajemen(): void
    {
        $responseInvalid = $this->post('/login', [
            'email' => 'tidakada@example.test',
            'password' => 'sembarang',
        ]);

        $responseInvalid->assertRedirect(route('login'));
        $responseInvalid->assertSessionHas('error');
        $this->assertGuest();

        $owner = User::query()->create([
            'name' => 'Owner Web',
            'email' => 'owner-web-login@example.test',
            'password' => 'password',
            'role' => UserRole::OWNER->value,
        ]);

        $responseManagement = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $responseManagement->assertRedirect(route('login'));
        $responseManagement->assertSessionHas('error');
        $this->assertGuest();
    }
}
