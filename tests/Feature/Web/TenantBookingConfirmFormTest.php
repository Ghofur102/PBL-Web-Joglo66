<?php

namespace Tests\Feature\Web;

use App\Models\FieldPrice;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingConfirmFormTest extends ServiceTestCase
{
    public function test_tenant_can_view_booking_confirmation_page(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_confirm_form');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_confirm_form');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'sunday',
            'start_time' => '06:00:00',
            'end_time' => '23:00:00',
            'price' => 100000,
        ]);

        $selectedSlots = json_encode([
            ['date' => ServiceTestData::DATE_25_OCT_2026, 'jam' => '10:00', 'jam_akhir' => '11:00', 'harga' => 100000],
        ]);

        $this->withoutVite();
        $response = $this->actingAs($tenant)->post(route('tenant.booking.confirm-form'), [
            'field_id' => $field->id,
            'selected_slots' => $selectedSlots,
        ]);

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.confirmation');
        $response->assertViewHasAll(['field', 'groupedSlots', 'totalPrice', 'refundTerms']);
    }

    public function test_confirm_form_fails_validation_with_invalid_payload(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_confirm_invalid');

        $this->withoutVite();
        $response = $this->actingAs($tenant)->post(route('tenant.booking.confirm-form'), []);

        $response->assertSessionHasErrors(['field_id', 'selected_slots']);
    }
}
