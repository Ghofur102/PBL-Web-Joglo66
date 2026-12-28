<?php

namespace Tests\Feature\Api;

use App\Enums\BookingDetailStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Payment;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class DuitkuCallbackTest extends ServiceTestCase
{
    public function test_duitku_callback_processes_valid_webhook_and_updates_payment(): void
    {
        config([
            'services.duitku.merchant_code' => 'TEST_MERCHANT',
            'services.duitku.merchant_key' => 'TEST_KEY',
        ]);

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_duitku_cb');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_duitku_cb');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            ServiceTestData::DATE_25_OCT_2026,
            ServiceTestData::TIME_10_00,
            ServiceTestData::TIME_11_00,
            BookingDetailStatus::WAITING->value
        );

        $reference = 'REF-API-CB-001';
        $amount = 100000;
        $orderId = "{$booking->id}-ORD-01";

        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => $reference,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'duitku',
            'amount' => $amount,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $signature = hash('sha256', 'TEST_MERCHANT'.$amount.$orderId.'TEST_KEY');

        $response = $this->postJson('/api/duitku/callback', [
            'merchantCode' => 'TEST_MERCHANT',
            'amount' => $amount,
            'merchantOrderId' => $orderId,
            'signature' => $signature,
            'reference' => $reference,
            'resultCode' => '00',
            'paymentCode' => 'VA_BCA',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'Success']);

        $payment->refresh();
        $detail->refresh();
        $this->assertSame(PaymentStatus::SUCCESS->value, $payment->status);
        $this->assertSame(BookingDetailStatus::ACTIVE->value, $detail->status);
    }

    public function test_duitku_callback_returns_400_on_bad_signature(): void
    {
        config([
            'services.duitku.merchant_code' => 'TEST_MERCHANT',
            'services.duitku.merchant_key' => 'TEST_KEY',
        ]);

        $response = $this->postJson('/api/duitku/callback', [
            'merchantCode' => 'TEST_MERCHANT',
            'amount' => 100000,
            'merchantOrderId' => '1-ORD-01',
            'signature' => 'invalid_signature',
            'reference' => 'REF-INVALID',
            'resultCode' => '00',
            'paymentCode' => 'VA_BCA',
        ]);

        $response->assertStatus(400);
    }
}
