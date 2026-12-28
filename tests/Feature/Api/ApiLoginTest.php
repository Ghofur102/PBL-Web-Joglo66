<?php

namespace Tests\Feature\Api;

use App\Models\FieldWorker;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class ApiLoginTest extends ServiceTestCase
{
    public function test_assigned_worker_can_login_via_api(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_api_login');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        $worker = User::query()->create([
            'name' => 'Worker Login',
            'email' => 'worker_api_login@example.test',
            'password' => Hash::make('password123'),
            'role' => ServiceTestData::ROLE_WORKER,
        ]);

        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $worker->id,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'worker_api_login@example.test',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['token', 'user']);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'wrong@example.test',
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(401);
    }
}
