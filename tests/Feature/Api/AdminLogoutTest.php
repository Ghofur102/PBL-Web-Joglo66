<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class AdminLogoutTest extends ServiceTestCase
{
    public function test_admin_can_logout_and_revoke_current_token(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_logout');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $worker = $this->createUser(ServiceTestData::ROLE_WORKER, 'worker_logout');

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        $token = $worker->createToken('api_test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/logout');

        $response->assertStatus(200);
        $this->assertSame(0, $worker->tokens()->count());
    }

    public function test_admin_logout_requires_authentication(): void
    {
        $response = $this->postJson('/api/admin/logout');

        $response->assertStatus(401);
    }
}
