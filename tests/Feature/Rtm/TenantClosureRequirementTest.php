<?php

namespace Tests\Feature\Rtm;

use App\Enums\BookingDetailStatus;
use App\Enums\CancelRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\FieldPrice;
use App\Models\FieldRefundRule;
use App\Models\FieldWorker;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

/**
 * Pengujian Berbasis RTM (FR-TNT-20, FR-TNT-21, FR-TNT-22)
 */
class TenantClosureRequirementTest extends ServiceTestCase
{
    /**
     * FR-TNT-20 | TC-TNT-20.1
     */
    public function test_tc_tnt_20_1_notifikasi_penutupan_tampil_dengan_opsi_tindak_lanjut(): void
    {
        \Carbon\Carbon::setTestNow('2026-10-14 10:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-closure', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-closure', 'Penyewa');
        $admin = $this->createUser(ServiceTestData::ROLE_WORKER, 'admin-closure', 'Admin');
        $field = $this->createField($owner, 'Lapangan Tutup');
        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $admin->id,
        ]);

        $booking = $this->createBooking($tenant, $field, 'Tim Terdampak', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            '2026-10-15',
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::ACTIVE->value
        );

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/close-field', [
            'fk_field_id' => $field->id,
            'field_closure_start_time' => '2026-10-15 08:00:00',
            'field_closure_end_time' => '2026-10-15 09:00:00',
            'reason' => 'Perbaikan lampu',
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('field_closures', [
            'fk_field_id' => $field->id,
            'reason' => 'Perbaikan lampu',
        ]);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::FIELD_CLOSURE->value,
        ]);

        $notification = $tenant->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertSame('field_closure_by_admin', $notification->data['type']);

        $notificationPage = $this->actingAs($tenant)->get(route('tenant.notifications.index'));
        $notificationPage->assertOk();
        $notificationPage->assertSee('Jadwal Bermain Ditutup');
        $notificationPage->assertSee('Reschedule');
        $notificationPage->assertSee('Cancel');
    }

    /**
     * FR-TNT-21 | TC-TNT-21.1
     */
    public function test_tc_tnt_21_1_reschedule_akibat_penutupan_tanpa_biaya_tambahan(): void
    {
        \Carbon\Carbon::setTestNow('2026-10-14 10:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-closure-res', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-closure-res', 'Penyewa');
        $field = $this->createField($owner, 'Lapangan Tutup Reschedule');

        $booking = $this->createBooking($tenant, $field, 'Tim Reschedule', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            '2026-10-15',
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::FIELD_CLOSURE->value
        );

        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'friday',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'price' => 100000,
        ]);
        $this->createSuccessfulPayment($detail, 100000, PaymentType::FINAL_PAYMENT->value);

        $response = $this->actingAs($tenant)->post(route('tenant.booking.process.reschedule'), [
            'detail_booking_id' => $detail->id,
            'new_play_date' => '2026-10-16',
            'new_start_play_time' => '08:00',
            'new_end_play_time' => '09:00',
            'reason' => 'Lapangan ditutup',
        ]);

        $response->assertRedirect(route('tenant.booking.history.show', $booking->id));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'play_date' => '2026-10-16',
            'start_play_time' => '08:00:00',
            'end_play_time' => '09:00:00',
            'status' => BookingDetailStatus::CLOSED_FIELD_RESCHEDULE->value,
        ]);
        $this->assertDatabaseHas('booking_reschedules', [
            'fk_booking_detail_id' => $detail->id,
            'old_date' => '2026-10-15',
            'new_play_date' => '2026-10-16',
            'approval_status' => 'approved',
            'status_refund' => 'none',
        ]);
        $this->assertDatabaseCount('payments', 1);
    }

    /**
     * FR-TNT-22 | TC-TNT-22.1
     */
    public function test_tc_tnt_22_1_cancel_akibat_penutupan_refund_100_persen(): void
    {
        \Carbon\Carbon::setTestNow('2026-10-14 10:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-closure-cancel', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-closure-cancel', 'Penyewa');
        $field = $this->createField($owner, 'Lapangan Tutup Cancel');

        $booking = $this->createBooking($tenant, $field, 'Tim Cancel Tutup', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            '2026-10-15',
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::FIELD_CLOSURE->value
        );

        FieldRefundRule::query()->create([
            'fk_field_id' => $field->id,
            'rule_type' => 'cancel',
            'min_hours_before' => 0,
            'refund_percent' => 0,
            'is_active' => true,
        ]);
        $this->createSuccessfulPayment($detail, 100000, PaymentType::FINAL_PAYMENT->value);

        $response = $this->actingAs($tenant)->post(route('tenant.booking.process.cancelled'), [
            'detail_booking_id' => $detail->id,
            'reason' => 'Lapangan ditutup',
            'field_id' => $field->id,
        ]);

        $response->assertRedirect(route('tenant.booking.history.show', $booking->id));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('booking_cancelled', [
            'fk_booking_detail_id' => $detail->id,
            'status_refund' => CancelRefundStatus::FULL->value,
            'approval_status' => 'approved',
        ]);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::CLOSED_FIELD_CANCELLED->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'fk_booking_detail_id' => $detail->id,
            'payment_type' => PaymentType::REFUND->value,
            'amount' => 100000,
            'status' => PaymentStatus::SUCCESS->value,
        ]);
        $this->assertDatabaseCount('payments', 2);
    }
}
