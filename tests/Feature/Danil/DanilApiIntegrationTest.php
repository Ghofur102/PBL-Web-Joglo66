<?php

namespace Tests\Feature\Danil;

use App\Enums\GeneralStatus;
use App\Enums\UserRole;
use App\Models\Attribute;
use App\Models\Booking;
use App\Models\BookingAttribute;
use App\Models\BookingDetail;
use App\Models\Expense;
use App\Models\Field;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Unit\Services\Concerns\UsesIsolatedSqliteDatabase;

class DanilApiIntegrationTest extends TestCase
{
    use UsesIsolatedSqliteDatabase;

    private User $owner;
    private User $worker;
    private User $tenant;
    private Field $field;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSqliteDatabase();

        $this->owner = User::query()->create([
            'name' => 'Owner Joglo',
            'email' => 'owner-danil@example.test',
            'password' => 'password123',
            'role' => UserRole::OWNER->value,
        ]);

        $this->worker = User::query()->create([
            'name' => 'Admin Lapangan',
            'email' => 'worker-danil@example.test',
            'password' => 'password123',
            'role' => UserRole::WORKER->value,
        ]);

        $this->tenant = User::query()->create([
            'name' => 'Tenant Uji',
            'email' => 'tenant-danil@example.test',
            'password' => 'password123',
            'role' => UserRole::TENANT->value,
        ]);

        $this->field = Field::query()->create([
            'name' => 'Lapangan Utama',
            'category' => 'futsal',
            'fk_user_id' => $this->owner->id,
        ]);

        DB::table('field_workers')->insert([
            'fk_user_id' => $this->worker->id,
            'fk_field_id' => $this->field->id,
        ]);

        Sanctum::actingAs($this->worker);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->tearDownIsolatedSqliteDatabase();
        parent::tearDown();
    }

    public function test_api_admin_list_attribute(): void
    {
        Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Bola Futsal',
            'type' => 'Peralatan',
            'stock' => 10,
            'price_hour' => 5000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->getJson('/api/admin/list-attribute');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Bola Futsal');
    }

    public function test_api_admin_attribute_types(): void
    {
        Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Rompi Latihan',
            'type' => 'Perlengkapan',
            'stock' => 12,
            'price_hour' => 2000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->getJson('/api/admin/attribute-types');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['Perlengkapan']);
    }

    public function test_api_admin_detail_attribute(): void
    {
        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Sepatu Futsal',
            'type' => 'Alas Kaki',
            'stock' => 6,
            'price_hour' => 15000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->getJson("/api/admin/detail-attribute/{$attribute->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $attribute->id)
            ->assertJsonPath('data.name', 'Sepatu Futsal');
    }

    public function test_api_admin_create_attribute(): void
    {
        $response = $this->postJson('/api/admin/create-attribute', [
            'fk_field_id' => $this->field->id,
            'name' => 'Sarung Tangan Kiper',
            'type' => 'Peralatan',
            'stock' => 4,
            'price_hour' => 10000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Sarung Tangan Kiper');

        $this->assertDatabaseHas('attributes', [
            'fk_field_id' => $this->field->id,
            'name' => 'Sarung Tangan Kiper',
            'stock' => 4,
        ]);
    }

    public function test_api_admin_update_attribute(): void
    {
        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Bola Lama',
            'type' => 'Peralatan',
            'stock' => 5,
            'price_hour' => 5000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->postJson("/api/admin/update-attribute/{$attribute->id}", [
            'name' => 'Bola Baru',
            'stock' => 8,
            'price_hour' => 7500,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Bola Baru');

        $this->assertDatabaseHas('attributes', [
            'id' => $attribute->id,
            'name' => 'Bola Baru',
            'stock' => 8,
        ]);
    }

    public function test_api_admin_delete_attribute(): void
    {
        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Cone Latihan',
            'type' => 'Peralatan',
            'stock' => 20,
            'price_hour' => 3000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->postJson("/api/admin/delete-attribute/{$attribute->id}");

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('attributes', [
            'id' => $attribute->id,
        ]);
    }

    public function test_api_admin_toggle_attribute_status(): void
    {
        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Rompi Tim',
            'type' => 'Perlengkapan',
            'stock' => 10,
            'price_hour' => 2000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->postJson("/api/admin/toggle-attribute-status/{$attribute->id}");

        $this->assertSame(200, $response->status(), $response->getContent());
        $response->assertJsonPath('success', true)
            ->assertJsonPath('data.status', GeneralStatus::INACTIVE->value);
    }

    public function test_api_admin_active_bookings(): void
    {
        Carbon::setTestNow('2026-10-25 09:00:00');

        $booking = Booking::query()->create([
            'fk_user_id' => $this->tenant->id,
            'fk_field_id' => $this->field->id,
            'booking_date' => '2026-10-25',
            'team_name' => 'Garuda FC',
            'customer_phone' => '081234567890',
        ]);

        $detail = BookingDetail::query()->create([
            'fk_booking_id' => $booking->id,
            'play_date' => '2026-10-25',
            'start_play_time' => '10:00:00',
            'end_play_time' => '11:00:00',
            'price' => 100000,
            'status' => 'waiting',
        ]);

        $response = $this->getJson('/api/admin/active-bookings');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.detail_id', $detail->id)
            ->assertJsonPath('data.0.team_name', 'Garuda FC');
    }

    public function test_api_admin_rent_attribute(): void
    {
        $booking = Booking::query()->create([
            'fk_user_id' => $this->tenant->id,
            'fk_field_id' => $this->field->id,
            'booking_date' => '2026-10-25',
            'team_name' => 'Joglo United',
            'customer_phone' => '081234567890',
        ]);

        $detail = BookingDetail::query()->create([
            'fk_booking_id' => $booking->id,
            'play_date' => '2026-10-25',
            'start_play_time' => '10:00:00',
            'end_play_time' => '12:00:00',
            'price' => 200000,
            'status' => 'active',
        ]);

        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Bola Match',
            'type' => 'Peralatan',
            'stock' => 5,
            'price_hour' => 5000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $response = $this->postJson('/api/admin/rent-attribute', [
            'fk_booking_detail_id' => $detail->id,
            'transaction_date' => '2026-10-25',
            'duration_hours' => 2,
            'customer_name' => 'Danil',
            'customer_phone' => '081234567890',
            'items' => [
                ['fk_attribute_id' => $attribute->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('attributes', [
            'id' => $attribute->id,
            'stock' => 3,
        ]);
    }

    public function test_api_admin_return_rent_attribute(): void
    {
        $booking = Booking::query()->create([
            'fk_user_id' => $this->tenant->id,
            'fk_field_id' => $this->field->id,
            'booking_date' => '2026-10-25',
            'team_name' => 'Joglo United',
        ]);

        $detail = BookingDetail::query()->create([
            'fk_booking_id' => $booking->id,
            'play_date' => '2026-10-25',
            'start_play_time' => '10:00:00',
            'end_play_time' => '11:00:00',
            'price' => 100000,
            'status' => 'active',
        ]);

        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Rompi',
            'type' => 'Perlengkapan',
            'stock' => 3,
            'price_hour' => 2000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $rental = BookingAttribute::query()->create([
            'fk_booking_detail_id' => $detail->id,
            'fk_attribute_id' => $attribute->id,
            'quantity' => 2,
            'price' => 2000,
            'total' => 4000,
            'duration_hours' => 1,
            'transaction_date' => '2026-10-25',
            'status' => 'dipinjam',
            'customer_name' => 'Danil',
            'customer_phone' => '081234567890',
        ]);

        $response = $this->postJson("/api/admin/return-rent-attribute/{$rental->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'dikembalikan');

        $this->assertDatabaseHas('attributes', [
            'id' => $attribute->id,
            'stock' => 5,
        ]);
    }

    public function test_api_admin_detail_rent_attribute(): void
    {
        $booking = Booking::query()->create([
            'fk_user_id' => $this->tenant->id,
            'fk_field_id' => $this->field->id,
            'booking_date' => '2026-10-25',
            'team_name' => 'Joglo United',
        ]);

        $detail = BookingDetail::query()->create([
            'fk_booking_id' => $booking->id,
            'play_date' => '2026-10-25',
            'start_play_time' => '10:00:00',
            'end_play_time' => '11:00:00',
            'price' => 100000,
            'status' => 'active',
        ]);

        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Bola Pro',
            'type' => 'Peralatan',
            'stock' => 5,
            'price_hour' => 5000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        $rental = BookingAttribute::query()->create([
            'fk_booking_detail_id' => $detail->id,
            'fk_attribute_id' => $attribute->id,
            'quantity' => 1,
            'price' => 5000,
            'total' => 5000,
            'duration_hours' => 1,
            'transaction_date' => '2026-10-25',
            'status' => 'dipinjam',
            'customer_name' => 'Danil',
            'customer_phone' => '081234567890',
        ]);

        $response = $this->getJson("/api/admin/detail-rent-attribute/{$rental->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $rental->id)
            ->assertJsonPath('data.customer_name', 'Danil');
    }

    public function test_api_admin_history_rent_attribute(): void
    {
        $booking = Booking::query()->create([
            'fk_user_id' => $this->tenant->id,
            'fk_field_id' => $this->field->id,
            'booking_date' => '2026-10-25',
            'team_name' => 'Joglo United',
        ]);

        $detail = BookingDetail::query()->create([
            'fk_booking_id' => $booking->id,
            'play_date' => '2026-10-25',
            'start_play_time' => '10:00:00',
            'end_play_time' => '11:00:00',
            'price' => 100000,
            'status' => 'active',
        ]);

        $attribute = Attribute::query()->create([
            'fk_field_id' => $this->field->id,
            'name' => 'Bola History',
            'type' => 'Peralatan',
            'stock' => 5,
            'price_hour' => 5000,
            'status' => GeneralStatus::ACTIVE->value,
        ]);

        BookingAttribute::query()->create([
            'fk_booking_detail_id' => $detail->id,
            'fk_attribute_id' => $attribute->id,
            'quantity' => 1,
            'price' => 5000,
            'total' => 5000,
            'duration_hours' => 1,
            'transaction_date' => '2026-10-25',
            'status' => 'dikembalikan',
            'customer_name' => 'Danil',
            'customer_phone' => '081234567890',
        ]);

        $response = $this->getJson('/api/admin/history-rent-attribute');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_api_admin_expense_categories(): void
    {
        Expense::query()->create([
            'fk_field_id' => $this->field->id,
            'fk_user_id' => $this->worker->id,
            'name' => 'Lampu Lapangan',
            'category' => 'Perawatan',
            'quantity' => 2,
            'unit_price' => 50000,
            'expense_date' => '2026-10-25',
            'generate_at' => '2026-10-25',
        ]);

        $response = $this->getJson('/api/admin/expense-categories');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['Perawatan']);
    }

    public function test_api_admin_create_expense(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/admin/create-expense', [
            'name' => 'Air Mineral',
            'category' => 'Operasional',
            'quantity' => 5,
            'unit_price' => 10000,
            'date' => '2026-10-25',
            'note' => 'Stok gudang',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Air Mineral');

        $this->assertDatabaseHas('expenses', [
            'fk_field_id' => $this->field->id,
            'name' => 'Air Mineral',
            'quantity' => 5,
            'unit_price' => 10000,
        ]);
    }

    public function test_api_admin_update_expense(): void
    {
        $expense = Expense::query()->create([
            'fk_field_id' => $this->field->id,
            'fk_user_id' => $this->worker->id,
            'name' => 'Pembersih Lantai',
            'category' => 'Kebersihan',
            'quantity' => 1,
            'unit_price' => 20000,
            'expense_date' => '2026-10-25',
            'generate_at' => '2026-10-25',
        ]);

        $response = $this->postJson("/api/admin/update-expense/{$expense->id}", [
            'name' => 'Pembersih Lantai Premium',
            'category' => 'Kebersihan',
            'quantity' => 2,
            'unit_price' => 25000,
            'date' => '2026-10-26',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'name' => 'Pembersih Lantai Premium',
            'quantity' => 2,
            'unit_price' => 25000,
        ]);
    }

    public function test_api_admin_delete_expense(): void
    {
        $expense = Expense::query()->create([
            'fk_field_id' => $this->field->id,
            'fk_user_id' => $this->worker->id,
            'name' => 'Sapu Lapangan',
            'category' => 'Kebersihan',
            'quantity' => 1,
            'unit_price' => 15000,
            'expense_date' => '2026-10-25',
            'generate_at' => '2026-10-25',
        ]);

        $response = $this->postJson("/api/admin/delete-expense/{$expense->id}");

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('expenses', [
            'id' => $expense->id,
        ]);
    }
}
