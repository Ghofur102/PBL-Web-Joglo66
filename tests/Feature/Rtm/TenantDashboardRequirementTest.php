<?php

namespace Tests\Feature\Rtm;

use App\Models\Field;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

/**
 * Pengujian Berbasis RTM (FR-TNT-04)
 */
class TenantDashboardRequirementTest extends ServiceTestCase
{
    private function createDashboardFixture(): array
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-dashboard', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-dashboard', 'Penyewa');

        $activeField = Field::query()->create([
            'name' => 'Lapangan Aktif',
            'category' => 'futsal',
            'fk_user_id' => $owner->id,
            'status' => 'active',
        ]);

        $inactiveField = Field::query()->create([
            'name' => 'Lapangan Nonaktif',
            'category' => 'futsal',
            'fk_user_id' => $owner->id,
            'status' => 'inactive',
        ]);

        return [$tenant, $activeField, $inactiveField];
    }

    /**
     * FR-TNT-04 | TC-TNT-04.1 | Black Box (Laravel Feature Test)
     */
    public function test_tc_tnt_04_1_lapangan_aktif_tampil_di_halaman_utama(): void
    {
        [$tenant] = $this->createDashboardFixture();

        $response = $this->actingAs($tenant)->get(route('tenant.booking.dashboard'));

        $response->assertOk();
        $response->assertSee('Lapangan Aktif');
    }

    /**
     * FR-TNT-04 | TC-TNT-04.2 | Black Box (Laravel Feature Test)
     */
    public function test_tc_tnt_04_2_lapangan_nonaktif_tidak_tampil_di_halaman_utama(): void
    {
        [$tenant] = $this->createDashboardFixture();

        $response = $this->actingAs($tenant)->get(route('tenant.booking.dashboard'));

        $response->assertOk();
        $response->assertDontSee('Lapangan Nonaktif');
    }
}
