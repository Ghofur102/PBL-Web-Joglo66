<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminUpdateFieldTest extends ServiceTestCase
{
    public function test_admin_can_update_assigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_update_field');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_update_field');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/admin/update-field', [
            'id' => $field->id,
            'name' => 'Lapangan Diperbarui',
            'category' => 'futsal',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('fields', [
            'id' => $field->id,
            'name' => 'Lapangan Diperbarui',
        ]);
    }

    public function test_admin_cannot_update_unassigned_field(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_update_field_unauth');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $otherWorker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_update_field_unauth');

        Sanctum::actingAs($otherWorker);

        $response = $this->postJson('/api/admin/update-field', [
            'id' => $field->id,
            'name' => 'Unauthorized Update',
        ]);

        $response->assertStatus(403);
    }
}
