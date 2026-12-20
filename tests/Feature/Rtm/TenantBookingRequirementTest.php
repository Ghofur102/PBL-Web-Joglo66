<?php

namespace Tests\Feature\Rtm;

use App\Enums\BookingDetailStatus;
use App\Enums\CancelRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingCancelled;
use App\Models\BookingDetail;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\FieldRefundRule;
use App\Models\FieldWorker;
use App\Models\Payment;
use App\Models\User;
use App\Services\DuitkuService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

/**
 * Pengujian Berbasis RTM (FR-TNT-06 s/d FR-TNT-10 dan FR-TNT-16)
 */
class TenantBookingRequirementTest extends ServiceTestCase
{
    private const SLOT_DATE = '2026-10-20';
    private const NOW_BEFORE_BOOKING = '2026-10-15 07:00:00';

    private function createBookingContext(string $now = self::NOW_BEFORE_BOOKING): array
    {
        Carbon::setTestNow($now);

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-booking', 'Owner Booking');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-booking', 'Penyewa Booking');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        return [$owner, $tenant, $field];
    }

    private function addFieldPrice(Field $field, string $date, int $price = 100000): void
    {
        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => strtolower(Carbon::parse($date)->englishDayOfWeek),
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'price' => $price,
        ]);
    }

    private function makeBookingData(
        string $date,
        string $jam = '08:00',
        string $jamAkhir = '09:00',
        int $harga = 100000
    ): string {
        return json_encode([
            $date => [
                ['jam' => $jam, 'jam_akhir' => $jamAkhir, 'harga' => $harga],
            ],
        ]);
    }

    private function mockDuitku(): void
    {
        $mock = Mockery::mock(DuitkuService::class);
        $mock->shouldReceive('createInvoice')->andReturnUsing(function ($booking, $amount) {
            return (object) [
                'reference' => 'REF-'.$booking->id,
                'paymentUrl' => 'https://pay.test/'.$booking->id,
                'amount' => $amount,
            ];
        });

        $this->app->instance(DuitkuService::class, $mock);
    }

    private function storePayload(Field $field, string $date, array $overrides = []): array
    {
        return array_merge([
            'field_id' => $field->id,
            'team_name' => 'Tim Uji',
            'notes' => '-',
            'booking_data' => $this->makeBookingData($date),
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'refund_terms_accepted' => 1,
        ], $overrides);
    }

    private function createPendingBookingPayment(
        User $tenant,
        Field $field,
        string $playDate = self::SLOT_DATE,
        string $reference = 'PAY-PENDING-1',
        string $detailStatus = BookingDetailStatus::WAITING->value
    ): array {
        $booking = $this->createBooking($tenant, $field, 'Tim Pending', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail($booking, $playDate, '08:00:00', '09:00:00', $detailStatus);
        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'fk_booking_detail_id' => $detail->id,
            'reference_id' => $reference,
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'method' => 'transfer',
            'amount' => 100000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        return [$booking, $detail, $payment];
    }

    private function duitkuPayload(Booking $booking, Payment $payment, string $resultCode): array
    {
        $merchantCode = 'D_TEST';
        $apiKey = 'SECRET_TEST';
        config([
            'services.duitku.merchant_code' => $merchantCode,
            'services.duitku.merchant_key' => $apiKey,
        ]);

        $amount = (int) $payment->amount;
        $merchantOrderId = $booking->id.'-1';
        $signature = md5($merchantCode.$amount.$merchantOrderId.$apiKey);

        return [
            'merchantOrderId' => $merchantOrderId,
            'reference' => $payment->reference_id,
            'signature' => $signature,
            'amount' => $amount,
            'resultCode' => $resultCode,
            'paymentCode' => 'VC',
        ];
    }

    // =========================================================================
    // FR-TNT-06: Booking Lapangan
    // =========================================================================

    /**
     * FR-TNT-06 | TC-TNT-06.1
     */
    public function test_tc_tnt_06_1_berhasil_booking_dengan_data_valid(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE)
        );

        $response->assertOk();
        $response->assertViewIs('tenant.booking.checkout');

        $this->assertDatabaseHas('bookings', [
            'team_name' => 'Tim Uji',
            'fk_user_id' => $tenant->id,
        ]);
        $this->assertDatabaseHas('booking_details', [
            'play_date' => self::SLOT_DATE,
            'status' => BookingDetailStatus::WAITING->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'amount' => 50000,
            'status' => PaymentStatus::PENDING->value,
        ]);
    }

    /**
     * FR-TNT-06 | TC-TNT-06.2
     */
    public function test_tc_tnt_06_2_gagal_booking_id_lapangan_tidak_valid(): void
    {
        $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-booking-2', 'Penyewa');
        $tenant = User::query()->where('email', 'tenant-booking-2@example.test')->firstOrFail();

        $payload = [
            'field_id' => 999999,
            'team_name' => 'Tim Uji',
            'notes' => '-',
            'booking_data' => $this->makeBookingData(self::SLOT_DATE),
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'refund_terms_accepted' => 1,
        ];

        $response = $this->actingAs($tenant)->post(route('tenant.booking.store'), $payload);

        $response->assertSessionHasErrors('field_id');
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * FR-TNT-06 | TC-TNT-06.3
     */
    public function test_tc_tnt_06_3_gagal_booking_nama_tim_tidak_valid(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['team_name' => 'DELETE TABLE users'])
        );

        $response->assertSessionHasErrors('team_name');
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * FR-TNT-06 | TC-TNT-06.4
     */
    public function test_tc_tnt_06_4_gagal_booking_catatan_tidak_valid(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['notes' => 'DELETE TABLE users'])
        );

        $response->assertSessionHasErrors('notes');
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * FR-TNT-06 | TC-TNT-06.5
     */
    public function test_tc_tnt_06_5_gagal_booking_struktur_json_slot_tidak_valid(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $basePayload = $this->storePayload($field, self::SLOT_DATE);

        $responseBrokenJson = $this->actingAs($tenant)
            ->from(route('tenant.booking.dashboard'))
            ->post(route('tenant.booking.store'), array_merge($basePayload, ['booking_data' => '{']));

        $responseBrokenJson->assertSessionHasErrors('booking_data');

        $invalidStructure = json_encode(['slot lapangan dipilih' => '08-10-2026 08:00 - 09:00']);
        $responseInvalidStructure = $this->actingAs($tenant)
            ->from(route('tenant.booking.dashboard'))
            ->post(route('tenant.booking.store'), array_merge($basePayload, ['booking_data' => $invalidStructure]));

        $responseInvalidStructure->assertRedirect(route('tenant.booking.dashboard'));
        $responseInvalidStructure->assertSessionHasErrors('booking_data');
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * FR-TNT-06 | TC-TNT-06.6
     */
    public function test_tc_tnt_06_6_gagal_booking_slot_sudah_dikunci(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $this->mockDuitku();

        $lock = Cache::lock('lock_field_'.$field->id.'_date_'.self::SLOT_DATE.'_slot_08:00', 15);
        $this->assertTrue($lock->get());

        try {
            $response = $this->actingAs($tenant)->post(
                route('tenant.booking.store'),
                $this->storePayload($field, self::SLOT_DATE)
            );

            $response->assertRedirect(route('tenant.booking.dashboard'));
            $response->assertSessionHas('error');
            $this->assertDatabaseCount('bookings', 0);
        } finally {
            $lock->release();
        }
    }

    /**
     * FR-TNT-06 | TC-TNT-06.7
     */
    public function test_tc_tnt_06_7_gagal_booking_metode_pembayaran_tidak_valid(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => 'cicilan'])
        );

        $response->assertSessionHasErrors('payment_type');
        $this->assertDatabaseCount('bookings', 0);
    }

    // =========================================================================
    // FR-TNT-07: Batas Waktu Sesi
    // =========================================================================

    /**
     * FR-TNT-07 | TC-TNT-07.1
     */
    public function test_tc_tnt_07_1_booking_diizinkan_sebelum_waktu_sesi(): void
    {
        [$owner, $tenant, $field] = $this->createBookingContext('2026-10-15 07:59:00');
        $this->addFieldPrice($field, '2026-10-15');
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, '2026-10-15')
        );

        $response->assertOk();
        $response->assertViewIs('tenant.booking.checkout');
        $this->assertDatabaseHas('bookings', ['team_name' => 'Tim Uji', 'fk_user_id' => $tenant->id]);
    }

    /**
     * FR-TNT-07 | TC-TNT-07.2
     */
    public function test_tc_tnt_07_2_booking_ditolak_setelah_waktu_sesi(): void
    {
        [, $tenant, $field] = $this->createBookingContext('2026-10-15 08:01:00');
        $this->addFieldPrice($field, '2026-10-15');
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, '2026-10-15')
        );

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * FR-TNT-07 | TC-TNT-07.3
     */
    public function test_tc_tnt_07_3_booking_diizinkan_tepat_ambang_waktu_sesi(): void
    {
        [, $tenant, $field] = $this->createBookingContext('2026-10-15 08:00:00');
        $this->addFieldPrice($field, '2026-10-15');
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, '2026-10-15')
        );

        $response->assertOk();
        $response->assertViewIs('tenant.booking.checkout');
        $this->assertDatabaseHas('bookings', ['team_name' => 'Tim Uji', 'fk_user_id' => $tenant->id]);
    }

    // =========================================================================
    // FR-TNT-08: Metode Pembayaran DP
    // =========================================================================

    /**
     * FR-TNT-08 | TC-TNT-08.1
     */
    public function test_tc_tnt_08_1_metode_pembayaran_dp_nominal_setengah(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => PaymentType::DOWN_PAYMENT->value])
        );

        $response->assertOk();
        $this->assertDatabaseHas('payments', [
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'amount' => 50000,
            'status' => PaymentStatus::PENDING->value,
        ]);
        $this->assertDatabaseHas('booking_details', [
            'play_date' => self::SLOT_DATE,
            'price' => 100000,
        ]);
    }

    /**
     * FR-TNT-08 | TC-TNT-08.2
     */
    public function test_tc_tnt_08_2_tidak_dapat_mengosongkan_metode_pembayaran_dp(): void
    {
        [, $tenant, $field] = $this->createBookingContext();

        $booking = $this->createBooking($tenant, $field, 'Tim DP', ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail(
            $booking,
            self::SLOT_DATE,
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::ACTIVE->value
        );
        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => 'PAY-DP-EXIST',
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'method' => 'transfer',
            'amount' => 50000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => ''])
        );

        $response->assertSessionHasErrors('payment_type');
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'amount' => 50000,
        ]);
        $this->assertDatabaseCount('payments', 1);
    }

    /**
     * FR-TNT-08 | TC-TNT-08.3
     */
    public function test_tc_tnt_08_3_tidak_dapat_mengubah_dp_menjadi_lunas(): void
    {
        [, $tenant, $field] = $this->createBookingContext();

        $booking = $this->createBooking($tenant, $field, 'Tim DP', ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail(
            $booking,
            self::SLOT_DATE,
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::ACTIVE->value
        );
        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => 'PAY-DP-EXIST-2',
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
            'method' => 'transfer',
            'amount' => 50000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => PaymentType::FINAL_PAYMENT->value])
        );

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'payment_type' => PaymentType::DOWN_PAYMENT->value,
        ]);
    }

    // =========================================================================
    // FR-TNT-09: Metode Pembayaran Lunas
    // =========================================================================

    /**
     * FR-TNT-09 | TC-TNT-09.1
     */
    public function test_tc_tnt_09_1_metode_pembayaran_lunas_nominal_penuh(): void
    {
        [, $tenant, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $this->mockDuitku();

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => PaymentType::FINAL_PAYMENT->value])
        );

        $response->assertOk();
        $this->assertDatabaseHas('payments', [
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'amount' => 100000,
            'status' => PaymentStatus::PENDING->value,
        ]);
    }

    /**
     * FR-TNT-09 | TC-TNT-09.2
     */
    public function test_tc_tnt_09_2_tidak_dapat_mengosongkan_metode_pembayaran_lunas(): void
    {
        [, $tenant, $field] = $this->createBookingContext();

        $booking = $this->createBooking($tenant, $field, 'Tim Lunas', ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail(
            $booking,
            self::SLOT_DATE,
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::ACTIVE->value
        );
        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => 'PAY-FINAL-EXIST',
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'transfer',
            'amount' => 100000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => ''])
        );

        $response->assertSessionHasErrors('payment_type');
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
        ]);
        $this->assertDatabaseCount('payments', 1);
    }

    /**
     * FR-TNT-09 | TC-TNT-09.3
     */
    public function test_tc_tnt_09_3_tidak_dapat_mengubah_lunas_menjadi_dp(): void
    {
        [, $tenant, $field] = $this->createBookingContext();

        $booking = $this->createBooking($tenant, $field, 'Tim Lunas', ServiceTestData::PHONE_PRIMARY);
        $this->createBookingDetail(
            $booking,
            self::SLOT_DATE,
            '08:00:00',
            '09:00:00',
            BookingDetailStatus::ACTIVE->value
        );
        $payment = Payment::query()->create([
            'fk_booking_id' => $booking->id,
            'reference_id' => 'PAY-FINAL-EXIST-2',
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
            'method' => 'transfer',
            'amount' => 100000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $response = $this->actingAs($tenant)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE, ['payment_type' => PaymentType::DOWN_PAYMENT->value])
        );

        $response->assertRedirect(route('tenant.booking.dashboard'));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'payment_type' => PaymentType::FINAL_PAYMENT->value,
        ]);
    }

    // =========================================================================
    // FR-TNT-10: Timer Pembayaran dan Double Booking
    // =========================================================================

    /**
     * FR-TNT-10 | TC-TNT-10.1
     */
    public function test_tc_tnt_10_1_pembayaran_ditolak_saat_timer_habis(): void
    {
        [$owner, $tenant, $field] = $this->createBookingContext('2026-10-15 08:00:00');
        [$booking, $detail, $payment] = $this->createPendingBookingPayment($tenant, $field, '2026-10-15');

        Carbon::setTestNow('2026-10-15 08:15:01');

        $response = $this->postJson('/api/duitku/callback', $this->duitkuPayload($booking, $payment, '00'));

        $response->assertOk();
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::FAILED->value,
        ]);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::CANCELLED->value,
        ]);
    }

    /**
     * FR-TNT-10 | TC-TNT-10.2
     */
    public function test_tc_tnt_10_2_slot_kembali_terbuka_setelah_timer_habis(): void
    {
        [, $tenant, $field] = $this->createBookingContext('2026-10-15 10:00:00');
        $this->addFieldPrice($field, self::SLOT_DATE);
        [$booking, $detail, $payment] = $this->createPendingBookingPayment($tenant, $field);

        Payment::query()->whereKey($payment->id)->update([
            'created_at' => now()->subMinutes(61),
        ]);

        $this->artisan('booking:cancel-expired')->assertSuccessful();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::FAILED->value,
        ]);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::CANCELLED->value,
        ]);

        $tenantB = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-booking-b', 'Penyewa B');
        $this->mockDuitku();

        $response = $this->actingAs($tenantB)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE)
        );

        $response->assertOk();
        $response->assertViewIs('tenant.booking.checkout');
        $this->assertDatabaseHas('bookings', [
            'fk_user_id' => $tenantB->id,
            'team_name' => 'Tim Uji',
        ]);
    }

    /**
     * FR-TNT-10 | TC-TNT-10.3
     */
    public function test_tc_tnt_10_3_pembayaran_diterima_tepat_15_menit(): void
    {
        [, $tenant, $field] = $this->createBookingContext('2026-10-15 08:00:00');
        [$booking, $detail, $payment] = $this->createPendingBookingPayment($tenant, $field, '2026-10-15');

        Carbon::setTestNow('2026-10-15 08:15:00');

        $response = $this->postJson('/api/duitku/callback', $this->duitkuPayload($booking, $payment, '00'));

        $response->assertOk();
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::SUCCESS->value,
        ]);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::ACTIVE->value,
        ]);
    }

    /**
     * FR-TNT-10 | TC-TNT-10.4
     */
    public function test_tc_tnt_10_4_double_booking_hanya_satu_pembayaran_diterima(): void
    {
        [, $tenantA, $field] = $this->createBookingContext();
        $this->addFieldPrice($field, self::SLOT_DATE);
        $this->mockDuitku();

        $tenantB = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-booking-b2', 'Penyewa B');

        $responseA = $this->actingAs($tenantA)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE)
        );
        $responseA->assertOk();
        $responseA->assertViewIs('tenant.booking.checkout');

        $responseB = $this->actingAs($tenantB)->post(
            route('tenant.booking.store'),
            $this->storePayload($field, self::SLOT_DATE)
        );
        $responseB->assertRedirect(route('tenant.booking.dashboard'));
        $responseB->assertSessionHas('error');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    // =========================================================================
    // FR-TNT-16: Status dan Nominal Refund Pengajuan Cancel
    // =========================================================================

    /**
     * FR-TNT-16 | TC-TNT-16.1
     */
    public function test_tc_tnt_16_1_status_menunggu_dan_estimasi_refund_cancel(): void
    {
        Carbon::setTestNow('2026-10-20 10:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-cancel-rtm', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-cancel-rtm', 'Penyewa');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        $booking = $this->createBooking($tenant, $field, 'Tim Refund', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            ServiceTestData::DATE_25_OCT_2026,
            ServiceTestData::TIME_10_00,
            ServiceTestData::TIME_11_00,
            BookingDetailStatus::ACTIVE->value
        );
        FieldRefundRule::query()->create([
            'fk_field_id' => $field->id,
            'rule_type' => 'cancel',
            'min_hours_before' => 0,
            'refund_percent' => 100,
            'is_active' => true,
        ]);
        $this->createSuccessfulPayment($detail, 100000, PaymentType::FINAL_PAYMENT->value);

        $form = $this->actingAs($tenant)->get(route('tenant.booking.form.cancelled', $detail->id));
        $form->assertOk();
        $form->assertViewIs('tenant.booking.cancel.index');
        $form->assertSee('Estimasi nominal refund');

        $review = $this->actingAs($tenant)->post(route('tenant.booking.confirmation.cancelled'), [
            'detail_booking_id' => $detail->id,
            'reason' => 'Jadwal bentrok',
        ]);
        $review->assertOk();
        $review->assertViewIs('tenant.booking.cancel.review');

        $process = $this->actingAs($tenant)->post(route('tenant.booking.process.cancelled'), [
            'detail_booking_id' => $detail->id,
            'reason' => 'Jadwal bentrok',
            'field_id' => $field->id,
        ]);
        $process->assertRedirect(route('tenant.booking.history.show', $booking->id));
        $process->assertSessionHas('success');

        $this->assertDatabaseHas('booking_cancelled', [
            'fk_booking_detail_id' => $detail->id,
            'approval_status' => 'pending',
            'status_refund' => CancelRefundStatus::FULL->value,
        ]);

        $history = $this->actingAs($tenant)->get(route('tenant.booking.history.show', $booking->id));
        $history->assertOk();
        $history->assertSee('Pengajuan Batal Diproses');
    }

    /**
     * FR-TNT-16 | TC-TNT-16.2
     */
    public function test_tc_tnt_16_2_admin_approve_cancel_menampilkan_status_dan_refund(): void
    {
        Carbon::setTestNow('2026-10-20 10:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner-approve', 'Owner');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant-approve', 'Penyewa');
        $admin = $this->createUser(ServiceTestData::ROLE_WORKER, 'admin-approve', 'Admin');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);
        FieldWorker::query()->create([
            'fk_field_id' => $field->id,
            'fk_user_id' => $admin->id,
        ]);
        $booking = $this->createBooking($tenant, $field, 'Tim Approve', ServiceTestData::PHONE_PRIMARY);
        $detail = $this->createBookingDetail(
            $booking,
            ServiceTestData::DATE_25_OCT_2026,
            ServiceTestData::TIME_10_00,
            ServiceTestData::TIME_11_00,
            BookingDetailStatus::ACTIVE->value
        );
        $this->createSuccessfulPayment($detail, 100000, PaymentType::FINAL_PAYMENT->value);
        BookingCancelled::query()->create([
            'fk_booking_detail_id' => $detail->id,
            'cancle_date' => '2026-10-20',
            'reason' => 'Jadwal bentrok',
            'status_refund' => CancelRefundStatus::FULL->value,
            'approval_status' => 'pending',
            'sender_by' => 'tenant',
        ]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/cancel-booking/{$detail->id}/approve", [
                'status_refund' => 'Full',
                'refund_amount' => 100000,
            ]);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('booking_cancelled', [
            'fk_booking_detail_id' => $detail->id,
            'approval_status' => 'approved',
            'status_refund' => CancelRefundStatus::FULL->value,
        ]);
        $this->assertDatabaseHas('booking_details', [
            'id' => $detail->id,
            'status' => BookingDetailStatus::CANCELLED->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'fk_booking_detail_id' => $detail->id,
            'payment_type' => PaymentType::REFUND->value,
            'amount' => 100000,
            'status' => PaymentStatus::SUCCESS->value,
        ]);

        $history = $this->actingAs($tenant)->get(route('tenant.booking.history.show', $booking->id));
        $history->assertOk();
        $history->assertSee('Sesi Dibatalkan (Cancel)');
        $history->assertSee('100.000');
    }
}
