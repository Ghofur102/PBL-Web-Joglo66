<?php

namespace Tests\Feature\Web;

use App\Models\FieldPrice;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingFetchSlotsTest extends ServiceTestCase
{
    public function test_tenant_can_fetch_hourly_slots_for_field_and_date(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_slots');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_slots');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'sunday',
            'start_time' => '06:00:00',
            'end_time' => '23:00:00',
            'price' => 100000,
        ]);

        $response = $this->actingAs($tenant)->getJson(route('tenant.booking.fetch-slots', [
            'field_id' => $field->id,
            'date' => ServiceTestData::DATE_25_OCT_2026,
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['slots']);
    }

    public function test_fetch_slots_fails_validation_when_missing_parameters(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_slots_invalid');

        $response = $this->actingAs($tenant)->getJson(route('tenant.booking.fetch-slots'));

        $response->assertStatus(422);
    }
}
