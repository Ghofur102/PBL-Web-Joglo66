<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminListBookingTest extends ServiceTestCase
{
    public function test_admin_can_list_bookings_for_assigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_list_book');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_list_book');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_list_book');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        $booking = $this->createBooking($tenant, $field, ServiceTestData::TEAM_PRIMARY, ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail($booking, ServiceTestData::DATE_25_OCT_2026, ServiceTestData::TIME_10_00, ServiceTestData::TIME_11_00, ServiceTestData::BOOKING_ACTIVE);

        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/admin/list-booking');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonFragment(['title' => ServiceTestData::TEAM_PRIMARY]);
    }

    public function test_admin_list_booking_requires_authentication(): void
    {
        $response = $this->getJson('/api/admin/list-booking');

        $response->assertStatus(401);
    }
}
