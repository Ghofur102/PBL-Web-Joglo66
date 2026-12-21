<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Laravel\Sanctum\Sanctum;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminProfileTest extends ServiceTestCase
{
    public function test_admin_can_retrieve_profile_with_managed_fields(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_profile');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_profile', 'Worker Profile');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/admin/profile');

        $response->assertStatus(200);
        $response->assertJsonFragment(['name' => 'Worker Profile']);
    }

    public function test_admin_profile_requires_authentication(): void
    {
        $response = $this->getJson('/api/admin/profile');

        $response->assertStatus(401);
    }
}
