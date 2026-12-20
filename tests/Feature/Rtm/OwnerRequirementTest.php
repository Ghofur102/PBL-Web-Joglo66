<?php

namespace Tests\Feature\Rtm;

use App\Enums\UserRole;
use App\Models\Field;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

/**
 * Pengujian Berbasis RTM (FR-OWN-01, FR-OWN-02, FR-OWN-03, FR-OWN-08, FR-OWN-09)
 */
class OwnerRequirementTest extends ServiceTestCase
{
    /**
     * FR-OWN-01 | TC-OWN-1.1
     */
    public function test_tc_own_1_1_pemilik_menambah_lapangan_baru(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-create-field', 'Owner');

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/owner/fields', [
            'name' => 'Lapangan Futsal A',
            'category' => 'futsal',
            'description' => 'Jl. Merdeka No. 1',
            'min_cancel_days' => 3,
        ]);

        $response->assertStatus(201);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('fields', [
            'name' => 'Lapangan Futsal A',
            'fk_user_id' => $owner->id,
        ]);
    }

    /**
     * FR-OWN-02 | TC-OWN-2.1
     */
    public function test_tc_own_2_1_pemilik_melihat_semua_lapangan_miliknya_saja(): void
    {
        $ownerA = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-a', 'Owner A');
        $ownerB = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-b', 'Owner B');

        foreach (['A1', 'A2'] as $name) {
            Field::query()->create([
                'name' => $name,
                'category' => 'futsal',
                'fk_user_id' => $ownerA->id,
            ]);
        }

        foreach (['B1', 'B2', 'B3'] as $name) {
            Field::query()->create([
                'name' => $name,
                'category' => 'futsal',
                'fk_user_id' => $ownerB->id,
            ]);
        }

        $response = $this->actingAs($ownerA, 'sanctum')->getJson('/api/owner/fields');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['name' => 'A1']);
        $response->assertJsonMissing(['name' => 'B1']);
    }

    /**
     * FR-OWN-03 | TC-OWN-3.1
     */
    public function test_tc_own_3_1_pemilik_mengedit_lapangan_dan_status_operasional(): void
    {
        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-edit-field', 'Owner');
        $field = Field::query()->create([
            'name' => 'Lapangan Futsal A',
            'category' => 'futsal',
            'fk_user_id' => $owner->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/owner/fields/{$field->id}/update", [
                'name' => 'Lapangan Futsal B',
                'category' => 'futsal',
                'description' => 'Deskripsi baru',
                'status' => 'inactive',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('fields', [
            'id' => $field->id,
            'name' => 'Lapangan Futsal B',
            'status' => 'inactive',
        ]);

        $invalid = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/owner/fields/{$field->id}/update", [
                'name' => 'Lapangan Futsal B',
                'category' => 'futsal',
                'status' => 'rusak',
            ]);

        $invalid->assertStatus(422);
        $this->assertDatabaseHas('fields', [
            'id' => $field->id,
            'status' => 'inactive',
        ]);
    }

    /**
     * FR-OWN-08 | TC-OWN-8.1
     */
    public function test_tc_own_8_1_login_pemilik_menghasilkan_token_role_owner(): void
    {
        $owner = User::query()->create([
            'name' => 'Owner Login',
            'email' => 'owner-login@example.test',
            'password' => Hash::make('password123'),
            'role' => UserRole::OWNER->value,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'owner-login@example.test',
            'password' => 'password123',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'user' => [
                'role' => UserRole::OWNER->value,
            ],
        ]);
        $response->assertJsonStructure(['token', 'user']);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $owner->id,
            'tokenable_type' => User::class,
        ]);
    }

    /**
     * FR-OWN-09 | TC-OWN-9.1
     */
    public function test_tc_own_9_1_login_mobile_ditolak_kredensial_salah_atau_akun_tenant(): void
    {
        User::query()->create([
            'name' => 'Owner Mobile',
            'email' => 'owner-mobile@example.test',
            'password' => Hash::make('password123'),
            'role' => UserRole::OWNER->value,
        ]);
        User::query()->create([
            'name' => 'Tenant Mobile',
            'email' => 'tenant-mobile@example.test',
            'password' => Hash::make('password123'),
            'role' => UserRole::TENANT->value,
        ]);

        $wrongPassword = $this->postJson('/api/login', [
            'email' => 'owner-mobile@example.test',
            'password' => 'salah-password',
        ]);
        $wrongPassword->assertStatus(401);
        $wrongPassword->assertJson([
            'success' => false,
            'message' => 'Email atau password salah.',
        ]);

        $tenantLogin = $this->postJson('/api/login', [
            'email' => 'tenant-mobile@example.test',
            'password' => 'password123',
        ]);
        $tenantLogin->assertStatus(403);
        $tenantLogin->assertJson([
            'success' => false,
            'message' => 'Akses ditolak. Aplikasi ini khusus untuk Manajemen.',
        ]);

        $lastResponse = null;
        for ($attempt = 0; $attempt < 7; $attempt++) {
            $lastResponse = $this->postJson('/api/login', [
                'email' => 'owner-mobile@example.test',
                'password' => 'salah-password',
            ]);
        }

        $lastResponse->assertStatus(429);
    }
}
