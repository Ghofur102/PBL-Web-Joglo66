<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\ServiceTestCase;
use Tests\ServiceTestData;

class ZamiWebRoutesTest extends ServiceTestCase
{
    public function test_tenant_can_view_profile_page(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_profile_view', 'Zami Tenant');

        $response = $this->actingAs($tenant)->get(route('profile.show'));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.auth.profile.detail');
        $response->assertViewHas('user', fn (User $u) => $u->id === $tenant->id);
    }

    public function test_non_tenant_cannot_view_profile_page(): void
    {
        $worker = $this->createUser(UserRole::WORKER->value, 'zami_worker_profile', 'Worker');

        $response = $this->actingAs($worker)->get(route('profile.show'));

        $response->assertStatus(403);
    }

    public function test_tenant_can_update_profile_successfully(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_profile_upd', 'Nama Lama');

        $response = $this->actingAs($tenant)->post(route('profile.update'), [
            'name' => 'Nama Baru',
            'phone' => '081234567890',
            'email' => 'zami_updated@example.test',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Profil berhasil diperbarui');
        $this->assertDatabaseHas('users', [
            'id' => $tenant->id,
            'name' => 'Nama Baru',
            'phone' => '081234567890',
            'email' => 'zami_updated@example.test',
        ], self::DATABASE_CONNECTION_APP);
    }

    public function test_tenant_update_profile_fails_with_invalid_phone(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_profile_inv', 'Tenant');

        $response = $this->actingAs($tenant)->post(route('profile.update'), [
            'name' => '',
            'phone' => '123',
            'email' => 'bukan-email',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['name', 'phone', 'email']);
    }

    public function test_tenant_can_view_transaction_history_list(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_trx_list', 'Tenant');

        $response = $this->actingAs($tenant)->get(route('tenant.booking.transaction'));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.history.index');
        $response->assertViewHasAll(['transactions', 'availableStatuses']);
    }

    public function test_guest_is_redirected_from_transaction_history(): void
    {
        $response = $this->get(route('tenant.booking.transaction'));

        $response->assertRedirect(route('login'));
    }

    public function test_tenant_can_view_own_booking_history_detail(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_hist_owner', 'Owner');
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_hist_tenant', 'Tenant');
        $field = $this->createField($owner, 'Lapangan Histori');
        $booking = $this->createBooking($tenant, $field, 'Tim Histori', '081234567891');
        $this->createBookingDetail(
            $booking,
            ServiceTestData::DATE_25_OCT_2026,
            '10:00:00',
            '11:00:00',
            'active',
        );

        $response = $this->actingAs($tenant)->get(route('tenant.booking.history.show', $booking->id));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.booking.history.show');
        $response->assertViewHas('booking', fn (Booking $b) => $b->id === $booking->id);
    }

    public function test_tenant_cannot_view_other_tenants_booking_history_detail(): void
    {
        $owner = $this->createUser(UserRole::OWNER->value, 'zami_hist_owner2', 'Owner');
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_hist_t1', 'Tenant 1');
        $otherTenant = $this->createUser(UserRole::TENANT->value, 'zami_hist_t2', 'Tenant 2');
        $field = $this->createField($owner, 'Lapangan Histori 2');
        $booking = $this->createBooking($tenant, $field, 'Tim Milik T1', '081234567892');

        $response = $this->actingAs($otherTenant)->get(route('tenant.booking.history.show', $booking->id));

        $response->assertStatus(404);
    }

    public function test_tenant_can_view_notifications_index(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_notif_idx', 'Tenant');
        $this->createUnreadNotification($tenant, 'cancel_info', '/tenant/booking/transactions');

        $response = $this->actingAs($tenant)->get(route('tenant.notifications.index'));

        $response->assertStatus(200);
        $response->assertViewIs('tenant.notifications.index');
        $response->assertViewHas('unreadCount', 1);
    }

    public function test_guest_is_redirected_from_notifications_index(): void
    {
        $response = $this->get(route('tenant.notifications.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_tenant_can_mark_single_notification_as_read(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_notif_read', 'Tenant');
        $notification = $this->createUnreadNotification($tenant, 'reschedule_info', '/tenant/booking/transactions');

        $response = $this->actingAs($tenant)->get(route('tenant.notifications.read', $notification->id));

        $response->assertRedirect('/tenant/booking/transactions');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_tenant_reading_missing_notification_redirects_to_index(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_notif_miss', 'Tenant');

        $response = $this->actingAs($tenant)->get(route('tenant.notifications.read', (string) Str::uuid()));

        $response->assertRedirect(route('tenant.notifications.index'));
    }

    public function test_tenant_can_mark_all_notifications_as_read(): void
    {
        $tenant = $this->createUser(UserRole::TENANT->value, 'zami_notif_all', 'Tenant');
        $this->createUnreadNotification($tenant, 'cancel_info', '/tenant/booking/transactions');
        $this->createUnreadNotification($tenant, 'reschedule_info', '/tenant/booking/transactions');

        $response = $this->actingAs($tenant)->post(route('tenant.notifications.readAll'));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertSame(0, $tenant->fresh()->unreadNotifications()->count());
    }

    public function test_guest_cannot_mark_all_notifications_as_read(): void
    {
        $response = $this->post(route('tenant.notifications.readAll'));

        $response->assertRedirect(route('login'));
    }

    private function createUnreadNotification(User $user, string $type, string $url): DatabaseNotification
    {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\GeneralBookingNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => [
                'type' => $type,
                'title' => 'Info Booking',
                'message' => 'Ada pembaruan status booking.',
                'url' => $url,
            ],
            'read_at' => null,
        ]);
    }
}
