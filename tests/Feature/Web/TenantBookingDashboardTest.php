<?php

namespace Tests\Feature\Web;

use App\Enums\GeneralStatus;
use App\Models\Field;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingDashboardTest extends ServiceTestCase
{
    public function test_tenant_can_view_booking_dashboard_with_active_fields(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_dash');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_dash');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        $this->withoutVite();
        $response = $this->actingAs($tenant)->get(route('tenant.booking.dashboard', ['field_id' => $field->id]));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.index');
        $response->assertViewHas('fields');
        $response->assertViewHas('selectedField');
    }

    public function test_guest_is_redirected_to_login_when_accessing_dashboard(): void
    {
        $response = $this->get(route('tenant.booking.dashboard'));

        $response->assertRedirect(route('login'));
    }
}
