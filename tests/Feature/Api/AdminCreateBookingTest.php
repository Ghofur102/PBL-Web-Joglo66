<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminCreateBookingTest extends ServiceTestCase
{
    public function test_admin_can_create_booking_for_assigned_field(): void
    {
        \Carbon\Carbon::setTestNow('2026-10-20 08:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_create_book');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_create_book');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_create_book');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        \App\Models\FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'monday',
            'start_time' => '06:00:00',
            'end_time' => '23:00:00',
            'price' => 100000,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/create-booking', [
            'user_id' => $tenant->id,
            'field_id' => $field->id,
            'team_name' => ServiceTestData::TEAM_PRIMARY,
            'booking_date' => ServiceTestData::DATE_25_OCT_2026,
            'customer_phone' => ServiceTestData::PHONE_PRIMARY,
            'customer_email' => 'tenant_create_book@example.test',
            'notes' => 'Booking oleh admin',
            'details' => [
                [
                    'play_date' => ServiceTestData::DATE_26_OCT_2026,
                    'start_play_time' => '10:00',
                    'end_play_time' => '11:00',
                    'price' => 100000,
                ],
            ],
        ]);

        $response->assertStatus(201);
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['success', 'message', 'data' => ['booking_id']]);
    }

    public function test_admin_cannot_create_booking_for_unassigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_create_book_unauth');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_create_book_unauth');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $otherWorker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_create_book_unauth');

        Sanctum::actingAs($otherWorker);

        $response = $this->postJson('/api/admin/create-booking', [
            'user_id' => $tenant->id,
            'field_id' => $field->id,
            'team_name' => ServiceTestData::TEAM_PRIMARY,
            'booking_date' => ServiceTestData::DATE_25_OCT_2026,
            'details' => [
                [
                    'play_date' => ServiceTestData::DATE_26_OCT_2026,
                    'start_play_time' => '10:00',
                    'end_play_time' => '11:00',
                    'price' => 100000,
                ],
            ],
        ]);

        $response->assertStatus(403);
    }
}
