<?php

namespace Tests\Feature\Web;

use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingCreateFormTest extends ServiceTestCase
{
    public function test_tenant_can_view_create_booking_form_with_field_id(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_create_form');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_create_form');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        $this->withoutVite();
        $response = $this->actingAs($tenant)->get(route('tenant.booking.create-form', ['field_id' => $field->id]));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.create');
        $response->assertViewHas('field');
    }

    public function test_create_form_redirects_to_dashboard_without_field_id(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_create_form_no_field');

        $response = $this->actingAs($tenant)->get(route('tenant.booking.create-form'));

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('info');
    }
}
