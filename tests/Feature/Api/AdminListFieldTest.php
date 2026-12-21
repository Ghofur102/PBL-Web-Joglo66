<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminListFieldTest extends ServiceTestCase
{
    public function test_admin_can_list_accessible_fields(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_list_field');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_list_field');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/admin/list-field');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonFragment(['name' => ServiceTestData::FIELD_PRIMARY]);
    }

    public function test_admin_list_field_requires_authentication(): void
    {
        $response = $this->getJson('/api/admin/list-field');

        $response->assertStatus(401);
    }
}
