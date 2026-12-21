<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Field;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\ServiceTestCase;

class ZamiApiRoutesTest extends ServiceTestCase
{
    public function test_admin_can_list_expenses(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_exp_owner', 'Owner');
        $field = $this->createField($owner, 'Lapangan Expense');

        Expense::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $owner->id,
            'name' => 'Beli Bola',
            'category' => 'Perlengkapan',
            'quantity' => 2,
            'unit_price' => 50000,
            'expense_date' => '2026-10-10',
            'generate_at' => '2026-10-10',
        ]);

        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/admin/list-expense');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_tenant_cannot_list_expenses(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_exp_tenant', 'Tenant');
        Sanctum::actingAs($tenant);

        $response = $this->getJson('/api/admin/list-expense');

        $response->assertStatus(403);
    }

    public function test_treasurer_can_get_salary_list(): void
    {
        $treasurer = $this->createUser(UserRole::TREASURER->value, 'zami_trs_list', 'Bendahara');
        Employee::query()->create([
            'name' => 'Karyawan Satu',
            'position' => 'Staff',
            'base_salary' => 1500000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($treasurer);
        $response = $this->getJson('/api/treasurer/gaji?bulan=10&tahun=2026');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_non_treasurer_cannot_get_salary_list(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_trs_worker', 'Worker');
        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/treasurer/gaji?bulan=10&tahun=2026');

        $response->assertStatus(403);
    }

    public function test_treasurer_can_update_salary(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_trs_upd_own', 'Owner');
        $this->createField($owner, 'Lapangan Gaji');
        $treasurer = $this->createUser(UserRole::TREASURER->value, 'zami_trs_upd', 'Bendahara');
        $employee = Employee::query()->create([
            'name' => 'Karyawan Gaji',
            'position' => 'Kasir',
            'base_salary' => 2000000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($treasurer);
        $response = $this->postJson('/api/treasurer/gaji/update', [
            'employee_id' => $employee->id,
            'bulan' => 10,
            'tahun' => 2026,
            'amount_paid' => 2000000,
            'bonus' => 100000,
            'deduction' => 0,
            'notes' => 'Gaji Oktober',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('employee_salaries', [
            'fk_employee_id' => $employee->id,
            'period_month' => 'october',
            'period_year' => 2026,
        ], self::DATABASE_CONNECTION_APP);
    }

    public function test_non_treasurer_cannot_update_salary(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_trs_owner', 'Owner');
        $employee = Employee::query()->create([
            'name' => 'Karyawan Gaji 2',
            'position' => 'Kasir',
            'base_salary' => 2000000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/treasurer/gaji/update', [
            'employee_id' => $employee->id,
            'bulan' => 10,
            'tahun' => 2026,
            'amount_paid' => 2000000,
        ]);

        $response->assertStatus(403);
    }

    public function test_treasurer_can_sync_salary_to_expense(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_sync_owner', 'Owner');
        $field = $this->createField($owner, 'Lapangan Sync');
        $treasurer = $this->createUser(UserRole::TREASURER->value, 'zami_trs_sync', 'Bendahara');
        DB::connection(self::DATABASE_CONNECTION_APP)->table('field_workers')->insert([
            'fk_user_id' => $treasurer->id,
            'fk_field_id' => $field->id,
        ]);
        $employee = Employee::query()->create([
            'name' => 'Karyawan Sync',
            'position' => 'Staff',
            'base_salary' => 1500000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($treasurer);
        $this->postJson('/api/treasurer/gaji/update', [
            'employee_id' => $employee->id,
            'bulan' => 10,
            'tahun' => 2026,
            'amount_paid' => 1500000,
        ])->assertStatus(200);

        $response = $this->postJson('/api/treasurer/gaji/sync', [
            'bulan' => 10,
            'tahun' => 2026,
            'field_id' => $field->id,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_non_treasurer_cannot_sync_salary(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_sync_w', 'Worker');
        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/treasurer/gaji/sync', [
            'bulan' => 10,
            'tahun' => 2026,
        ]);

        $response->assertStatus(403);
    }

    public function test_treasurer_can_logout_and_revoke_token(): void
    {
        $treasurer = $this->createUser(UserRole::TREASURER->value, 'zami_trs_out', 'Bendahara');
        $token = $treasurer->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/treasurer/logout');

        $response->assertStatus(200);
        $this->assertDatabaseCount('personal_access_tokens', 0, self::DATABASE_CONNECTION_APP);
    }

    public function test_treasurer_logout_fails_unauthenticated(): void
    {
        $response = $this->postJson('/api/treasurer/logout');

        $response->assertStatus(401);
    }

    public function test_owner_can_list_employees(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_idx', 'Owner');
        Employee::query()->create([
            'name' => 'Budi Karyawan',
            'position' => 'Staff',
            'base_salary' => 1800000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/owner/karyawan');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_unauthenticated_cannot_list_employees(): void
    {
        $response = $this->getJson('/api/owner/karyawan');

        $response->assertStatus(401);
    }

    public function test_owner_can_store_employee(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_str', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/karyawan', [
            'name' => 'Siti Karyawan',
            'phone_number' => '081299988877',
            'address' => 'Jl. Merdeka',
            'position' => 'Kasir',
            'base_salary' => 2000000,
            'is_system' => false,
        ]);

        $response->assertStatus(201);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('employees', ['name' => 'Siti Karyawan'], self::DATABASE_CONNECTION_APP);
    }

    public function test_owner_store_employee_fails_validation(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_val', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/karyawan', []);

        $response->assertStatus(422);
    }

    public function test_owner_can_update_employee(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_upd', 'Owner');
        $employee = Employee::query()->create([
            'name' => 'Nama Awal',
            'position' => 'Staff',
            'base_salary' => 1500000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/owner/karyawan/{$employee->id}/update", [
            'name' => 'Nama Diubah',
            'position' => 'Supervisor',
            'base_salary' => 2500000,
            'is_system' => false,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Nama Diubah'], self::DATABASE_CONNECTION_APP);
    }

    public function test_owner_update_missing_employee_returns_404(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_upd404', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/karyawan/99999/update', [
            'name' => 'Tidak Ada',
            'position' => 'Staff',
            'base_salary' => 1500000,
            'is_system' => false,
        ]);

        $response->assertStatus(404);
    }

    public function test_owner_can_delete_employee(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_del', 'Owner');
        $employee = Employee::query()->create([
            'name' => 'Karyawan Hapus',
            'position' => 'Staff',
            'base_salary' => 1500000,
            'join_date' => '2026-01-01',
            'status' => 'active',
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/owner/karyawan/{$employee->id}/delete");

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseMissing('employees', ['id' => $employee->id], self::DATABASE_CONNECTION_APP);
    }

    public function test_owner_delete_missing_employee_returns_404(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_emp_del404', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/karyawan/99999/delete');

        $response->assertStatus(404);
    }

    public function test_owner_can_list_fields(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_fld_idx', 'Owner');
        $this->createField($owner, 'Lapangan Owner');

        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/owner/fields');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_non_owner_cannot_list_owner_fields(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_fld_w', 'Worker');
        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/owner/fields');

        $response->assertStatus(403);
    }

    public function test_owner_can_store_field(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_fld_str', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/fields', [
            'name' => 'Lapangan Baru',
            'category' => 'futsal',
            'description' => 'Lapangan indoor',
        ]);

        $response->assertStatus(201);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('fields', ['name' => 'Lapangan Baru'], self::DATABASE_CONNECTION_APP);
    }

    public function test_non_owner_cannot_store_field(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_fld_str_w', 'Worker');
        Sanctum::actingAs($worker);

        $response = $this->postJson('/api/owner/fields', [
            'name' => 'Lapangan Ilegal',
            'category' => 'futsal',
        ]);

        $response->assertStatus(403);
    }

    public function test_owner_can_update_own_field(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_fld_upd', 'Owner');
        $field = $this->createField($owner, 'Lapangan Lama');

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/owner/fields/{$field->id}/update", [
            'name' => 'Lapangan Updated',
            'category' => 'mini soccer',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('fields', ['id' => $field->id, 'name' => 'Lapangan Updated'], self::DATABASE_CONNECTION_APP);
    }

    public function test_owner_update_missing_field_returns_404(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_fld_upd404', 'Owner');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/owner/fields/99999/update', [
            'name' => 'Tidak Ada',
            'category' => 'futsal',
        ]);

        $response->assertStatus(404);
    }

    public function test_owner_laporan_pdf_preview_returns_500_known_bug_and_401_for_guest(): void
    {
        $this->getJson('/api/owner/laporan-pdf/preview')->assertStatus(401);

        $owner = $this->createUser(UserRole::OWNER->value, 'zami_pdf_prev', 'Owner');
        Sanctum::actingAs($owner);

        // WEBSITE-BUG-03: method preview() belum didefinisikan pada DownloadReportController
        $this->getJson('/api/owner/laporan-pdf/preview')->assertStatus(500);
    }

    public function test_owner_can_download_laporan_pdf(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_pdf_dl', 'Owner');
        $token = $owner->createToken('download-token')->plainTextToken;

        $pdfMock = Mockery::mock();
        $pdfMock->shouldReceive('output')->once()->andReturn('%PDF-1.4 mock-content');
        $pdfFacade = Mockery::mock('alias:Barryvdh\\DomPDF\\Facade\\Pdf');
        $pdfFacade->shouldReceive('loadHtml')->once()->andReturn($pdfMock);

        $url = URL::signedRoute('owner.laporan.download', [
            'bulan' => 10,
            'tahun' => 2026,
            't' => $token,
        ]);
        $response = $this->get($url);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_tenant_cannot_download_owner_laporan_pdf(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_pdf_tnt', 'Tenant');
        $token = $tenant->createToken('tenant-download')->plainTextToken;

        $url = URL::signedRoute('owner.laporan.download', [
            'bulan' => 10,
            'tahun' => 2026,
            't' => $token,
        ]);
        $response = $this->get($url);

        $response->assertStatus(403);
    }

    public function test_owner_can_logout_and_revoke_token(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_own_out', 'Owner');
        $token = $owner->createToken('owner-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/owner/logout');

        $response->assertStatus(200);
        $this->assertDatabaseCount('personal_access_tokens', 0, self::DATABASE_CONNECTION_APP);
    }

    public function test_owner_logout_fails_unauthenticated(): void
    {
        $response = $this->postJson('/api/owner/logout');

        $response->assertStatus(401);
    }

    public function test_owner_can_get_monthly_report(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_rep_own', 'Owner');
        $this->createField($owner, 'Lapangan Laporan');

        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/laporan-bulanan?month=10&year=2026');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_worker_without_assigned_field_cannot_get_monthly_report(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_rep_w', 'Worker');
        Sanctum::actingAs($worker);

        $response = $this->getJson('/api/laporan-bulanan?month=10&year=2026');

        $response->assertStatus(403);
    }
}
