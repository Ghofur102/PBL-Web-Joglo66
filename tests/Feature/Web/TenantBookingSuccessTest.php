<?php

namespace Tests\Feature\Web;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Payment;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingSuccessTest extends ServiceTestCase
{
    public function test_tenant_can_view_booking_success_page(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_success');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_success');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail($booking, ServiceTestData::DATE_25_OCT_2026, ServiceTestData::TIME_10_00, ServiceTestData::TIME_11_00, ServiceTestData::BOOKING_ACTIVE);

        Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => 'REF-SUCCESS-001',
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'duitku',
            'amount' => 100000,
            'status' => PaymentStatus::SUCCESS->value,
        ]);

        $this->withoutVite();
        $response = $this->actingAs($tenant)->get(route('tenant.booking.success', $booking->id));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.success');
        $response->assertViewHas('booking');
    }

    public function test_booking_success_redirects_to_dashboard_when_booking_not_found(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_success_notfound');

        $response = $this->actingAs($tenant)->get(route('tenant.booking.success', 999999));

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('error');
    }
}
