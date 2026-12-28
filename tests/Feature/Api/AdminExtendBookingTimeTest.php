<?php

namespace Tests\Feature\Api;

use App\Models\FieldPrice;
use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminExtendBookingTimeTest extends ServiceTestCase
{
    public function test_admin_can_extend_booking_session_time(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_extend_book');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_extend_book');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_extend_book');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'sunday',
            'start_time' => '06:00:00',
            'end_time' => '23:00:00',
            'price' => 100000,
        ]);

        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail($booking, ServiceTestData::DATE_25_OCT_2026, ServiceTestData::TIME_10_00, ServiceTestData::TIME_11_00, ServiceTestData::BOOKING_ACTIVE);

        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/extend-booking-time', [
            'fk_booking_detail_id' => $detail->id,
            'extend_minutes' => 30,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $detail->refresh();
        $this->assertSame('11:30:00', $detail->end_play_time);
    }

    public function test_extend_booking_time_fails_validation_for_invalid_minutes(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_extend_invalid');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_extend_invalid');
        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);
        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/extend-booking-time', [
            'fk_booking_detail_id' => 1,
            'extend_minutes' => 15,
        ]);

        $response->assertStatus(422);
    }
}
