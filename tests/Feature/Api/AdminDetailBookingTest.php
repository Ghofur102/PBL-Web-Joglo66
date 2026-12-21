<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminDetailBookingTest extends ServiceTestCase
{
    public function test_admin_can_view_booking_detail_for_assigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_detail_book');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_detail_book');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_detail_book');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail($booking, ServiceTestData::DATE_25_OCT_2026, ServiceTestData::TIME_10_00, ServiceTestData::TIME_11_00, ServiceTestData::BOOKING_ACTIVE);

        Sanctum::actingAs($worker);

        $response = $this->getJson("/api/admin/detail-booking/{$detail->id}");

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_admin_gets_404_when_booking_detail_not_found(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_detail_book_404');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_detail_book_404');
        \App\Models\FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);
        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/admin/detail-booking/999999');

        $response->assertStatus(404);
    }
}
