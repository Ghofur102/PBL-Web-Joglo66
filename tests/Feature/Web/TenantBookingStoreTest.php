<?php

namespace Tests\Feature\Web;

use App\Models\FieldPrice;
use App\Services\DuitkuService;
use Carbon\Carbon;
use Mockery;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class TenantBookingStoreTest extends ServiceTestCase
{
    public function test_tenant_can_store_booking_and_proceed_to_checkout(): void
    {
        Carbon::setTestNow('2026-10-20 08:00:00');

        $owner = $this->createUser(ServiceTestData::ROLE_OWNER, 'owner_store_web');
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_store_web');
        $field = $this->createField($owner, ServiceTestData::FIELD_PRIMARY);

        FieldPrice::query()->create([
            'fk_field_id' => $field->id,
            'day_type' => 'sunday',
            'start_time' => '06:00:00',
            'end_time' => '23:00:00',
            'price' => 100000,
        ]);

        $this->withoutVite();

        $duitkuMock = Mockery::mock(DuitkuService::class);
        $duitkuMock->shouldReceive('createInvoice')
            ->once()
            ->andReturn((object) [
                'reference' => 'DUITKU-REF-WEB-001',
                'paymentUrl' => 'https://sandbox.duitku.com/pay/test',
            ]);
        $this->app->instance(DuitkuService::class, $duitkuMock);

        $bookingData = json_encode([
            ServiceTestData::DATE_25_OCT_2026 => [
                ['jam' => '10:00', 'jam_akhir' => '11:00', 'harga' => 100000],
            ],
        ]);

        $response = $this->actingAs($tenant)->post(route('tenant.booking.store'), [
            'field_id' => $field->id,
            'team_name' => ServiceTestData::TEAM_PRIMARY,
            'notes' => 'Catatan test',
            'booking_data' => $bookingData,
            'payment_type' => 'final payment',
            'refund_terms_accepted' => '1',
        ]);

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.checkout');
        $response->assertViewHasAll(['booking', 'reference', 'amountToPay']);
    }

    public function test_store_booking_fails_validation_without_refund_terms(): void
    {
        $tenant = $this->createUser(ServiceTestData::ROLE_TENANT, 'tenant_store_invalid');

        $response = $this->actingAs($tenant)->post(route('tenant.booking.store'), [
            'team_name' => ServiceTestData::TEAM_PRIMARY,
        ]);

        $response->assertSessionHasErrors(['field_id', 'booking_data', 'payment_type', 'refund_terms_accepted']);
    }
}
