<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminCloseFieldTest extends ServiceTestCase
{
    public function test_admin_can_close_assigned_field(): void
    {
        Carbon::setTestNow('2026-10-20 08:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_close_field');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_close_field');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/close-field', [
            'fk_field_id' => $field->id,
            'field_closure_start_time' => '2026-10-25 08:00:00',
            'field_closure_end_time' => '2026-10-25 12:00:00',
            'reason' => 'Perawatan rumput lapangan',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonStructure(['success', 'data_field_closure', 'affected_bookings']);
    }

    public function test_admin_cannot_close_unassigned_field(): void
    {
        Carbon::setTestNow('2026-10-20 08:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_close_unauth');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $otherWorker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_close_unauth');

        Sanctum::actingAs($otherWorker);

        $response = $this->postJson('/api/admin/close-field', [
            'fk_field_id' => $field->id,
            'field_closure_start_time' => '2026-10-25 08:00:00',
            'field_closure_end_time' => '2026-10-25 12:00:00',
            'reason' => 'Perawatan rumput',
        ]);

        $response->assertStatus(403);
    }
}
