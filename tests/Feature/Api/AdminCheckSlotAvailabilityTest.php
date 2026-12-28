<?php

namespace Tests\Feature\Api;

use App\Models\FieldPrice;
use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminCheckSlotAvailabilityTest extends ServiceTestCase
{
    public function test_admin_can_check_slot_availability_for_assigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_avail');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_avail');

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

        Sanctum::actingAs($worker);

        $response = $this->getJson("/api/admin/check-slot-availability/{$field->id}/".ServiceTestData::DATE_25_OCT_2026);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['success', 'available_slots']);
    }

    public function test_check_slot_availability_fails_with_invalid_date_format(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_avail_invalid');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_avail_invalid');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->getJson("/api/admin/check-slot-availability/{$field->id}/25-10-2026");

        $response->assertStatus(422);
    }
}
