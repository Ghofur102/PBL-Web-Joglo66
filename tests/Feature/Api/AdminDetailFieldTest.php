<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminDetailFieldTest extends ServiceTestCase
{
    public function test_admin_can_view_accessible_field_detail(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_detail_field');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_detail_field');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->getJson("/api/admin/detail-field/{$field->id}");

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonPath('data.id', $field->id);
    }

    public function test_admin_cannot_view_unassigned_field_detail(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_detail_field_unauth');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $otherWorker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_detail_field_unauth');

        Sanctum::actingAs($otherWorker);

        $response = $this->getJson("/api/admin/detail-field/{$field->id}");

        $response->assertStatus(403);
    }
}
