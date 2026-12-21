<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentType;
use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminPaymentBookingTest extends ServiceTestCase
{
    public function test_admin_can_process_cash_payment_for_booking(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_pay_book');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_pay_book');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_pay_book');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail($booking, ServiceTestData::DATE_25_OCT_2026, ServiceTestData::TIME_10_00, ServiceTestData::TIME_11_00, ServiceTestData::BOOKING_WAITING);

        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/payment-booking', [
            'booking_id' => $booking->id,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'cash',
            'amount' => 100000,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['success', 'message', 'data' => ['payment_id', 'status']]);
    }

    public function test_admin_cannot_process_payment_for_unassigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_pay_book_unauth');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_pay_book_unauth');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $otherWorker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_pay_book_unauth');

        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);

        Sanctum::actingAs($otherWorker);

        $response = $this->postJson('/api/admin/payment-booking', [
            'booking_id' => $booking->id,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'cash',
            'amount' => 100000,
        ]);

        $response->assertStatus(403);
    }
}
