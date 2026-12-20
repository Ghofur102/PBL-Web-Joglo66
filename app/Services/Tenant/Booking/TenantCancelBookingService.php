<?php

namespace App\Services\Tenant\Booking;

use App\Enums\BookingDetailStatus;
use App\Enums\CancelRefundStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\BookingCancelled;
use App\Models\BookingDetail;
use App\Models\BookingReschedule;
use App\Models\FieldClosure;
use App\Models\FieldWorker;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\GeneralBookingNotification;
use App\Services\RefundRuleService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use UnexpectedValueException;

class TenantCancelBookingService
{
    private const DB_CONNECTION = 'mysql_joglo66_app';

    public function __construct(private readonly RefundRuleService $refundRuleService) {}

    public function getCancellationData(BookingDetail $detail): array
    {
        $field = $detail->booking->field;
        $minCancelDays = (int) ($field->min_cancel_days ?? 3);

        $playDate = Carbon::parse($detail->play_date)->startOfDay();
        $daysUntilPlay = Carbon::now()->startOfDay()->diffInDays($playDate, false);
        $netPaid = $this->calculatePaymentTotals($detail);
        $policy = $this->refundRuleService->getPolicy(
            (int) $field->id,
            'cancel',
            Carbon::parse($detail->play_date.' '.$detail->start_play_time, config('app.timezone'))
        );
        $isPaid = strtolower($detail->status) !== 'waiting';
        $canSubmit = $isPaid && $policy['isWithinWindow'] && $policy['terms'] !== [];

        $isRefundable = $daysUntilPlay >= $minCancelDays;
        $refundAmount = $isRefundable ? $netPaid : 0;

        return [
            'playDate' => $playDate,
            'daysUntilPlay' => $daysUntilPlay,
            'minCancelDays' => $minCancelDays,
            'netPaid' => $netPaid,
            'isRefundable' => $isRefundable,
            'refundAmount' => $refundAmount,
            'terms' => $policy['terms'],
            'deadline' => $policy['deadline'],
            'currentPercent' => $policy['currentPercent'],
            'estimateRefundAmount' => $policy['currentPercent'] === null
                ? null
                : (int) round($netPaid * $policy['currentPercent'] / 100),
            'isPaid' => $isPaid,
            'canSubmit' => $canSubmit,
        ];
    }

    public function processCancellation(BookingDetail $detail, string $reason): void
    {
        if ($this->isFieldClosureDetail($detail)) {
            $this->processClosureCancellation($detail, $reason);

            return;
        }

        if (strtolower($detail->status) === 'waiting') {
            throw new UnexpectedValueException('Pesanan yang belum dibayar tidak dapat diajukan cancel.');
        }

        $policy = $this->getPolicy($detail);
        if ($policy['terms'] === []) {
            throw new UnexpectedValueException('Hubungi admin lapangan untuk kebijakan pembatalan.');
        }
        if (! $policy['isWithinWindow']) {
            throw new UnexpectedValueException('Mohon maaf, pengajuan cancel ditolak karena telah melewati batas maksimal waktu pengajuan.');
        }

        if ($detail->status === BookingDetailStatus::CANCELLED->value) {
            throw new DomainException('Booking ini sudah dibatalkan sebelumnya.');
        }

        $existingPendingCancel = BookingCancelled::where('fk_booking_detail_id', $detail->id)
            ->where('approval_status', 'pending')
            ->exists();

        if ($existingPendingCancel) {
            throw new DomainException('Pengajuan pembatalan untuk booking ini sedang menunggu persetujuan.');
        }

        $existingPendingReschedule = BookingReschedule::where('fk_booking_detail_id', $detail->id)
            ->where('approval_status', 'pending')
            ->exists();

        if ($existingPendingReschedule) {
            throw new DomainException('Tidak dapat mengajukan pembatalan karena sesi ini sedang menunggu persetujuan reschedule.');
        }

        $cancellationData = $this->getCancellationData($detail);
        $tenantUser = Auth::user();
        $field = $detail->booking->field;

        DB::connection(self::DB_CONNECTION)->transaction(function () use ($detail, $reason, $cancellationData, $tenantUser, $field) {
            BookingCancelled::create([
                'fk_booking_detail_id' => $detail->id,
                'cancle_date' => now()->toDateString(),
                'reason' => $reason,
                'status_refund' => $cancellationData['isRefundable']
                    ? CancelRefundStatus::FULL->value
                    : CancelRefundStatus::NONE->value,
                'approval_status' => 'pending',
                'sender_by' => 'tenant',
            ]);

            $workerUserIds = FieldWorker::query()
                ->where('fk_field_id', $field->id)
                ->pluck('fk_user_id');

            $workers = User::whereIn('id', $workerUserIds)->get();
            if ($workers->isNotEmpty()) {
                Notification::send($workers, new GeneralBookingNotification([
                    'title' => 'Pengajuan Pembatalan Booking',
                    'message' => "Penyewa {$tenantUser->name} mengajukan pembatalan booking #{$detail->fk_booking_id}. Alasan: {$reason}",
                    'type' => 'cancel_request',
                    'booking_id' => $detail->fk_booking_id,
                    'booking_detail_id' => $detail->id,
                    'url' => "/admin/detail-booking/{$detail->fk_booking_id}",
                    'sender_id' => $tenantUser->id,
                    'sender_name' => $tenantUser->name,
                    'sender_role' => 'tenant',
                ]));
            }

            if ($field->fk_user_id) {
                $owner = User::find($field->fk_user_id);
                if ($owner) {
                    $owner->notify(new GeneralBookingNotification([
                        'title' => 'Info Pengajuan Pembatalan',
                        'message' => "Penyewa {$tenantUser->name} mengajukan pembatalan booking #{$detail->fk_booking_id} pada {$field->name}.",
                        'type' => 'cancel_info',
                        'booking_id' => $detail->fk_booking_id,
                        'booking_detail_id' => $detail->id,
                        'url' => "/owner/detail-booking/{$detail->fk_booking_id}",
                        'sender_id' => $tenantUser->id,
                        'sender_name' => $tenantUser->name,
                        'sender_role' => 'tenant',
                    ]));
                }
            }
        });
    }

    private function isFieldClosureDetail(BookingDetail $detail): bool
    {
        return strtolower((string) $detail->status) === BookingDetailStatus::FIELD_CLOSURE->value;
    }

    private function processClosureCancellation(BookingDetail $detail, string $reason): void
    {
        $field = $detail->booking->field;
        $netPaid = $this->calculatePaymentTotals($detail);
        $closureId = FieldClosure::query()
            ->where('fk_field_id', $field->id)
            ->where('field_closure_start_time', '<', $detail->play_date.' '.$detail->end_play_time)
            ->where('field_closure_end_time', '>', $detail->play_date.' '.$detail->start_play_time)
            ->value('id');

        DB::connection(self::DB_CONNECTION)->transaction(function () use ($detail, $reason, $netPaid, $closureId) {
            BookingCancelled::create([
                'fk_booking_detail_id' => $detail->id,
                'fk_field_closure_id' => $closureId,
                'cancle_date' => now()->toDateString(),
                'reason' => $reason,
                'status_refund' => CancelRefundStatus::FULL->value,
                'approval_status' => 'approved',
                'sender_by' => 'tenant',
            ]);

            $detail->update([
                'status' => BookingDetailStatus::CLOSED_FIELD_CANCELLED->value,
            ]);

            if ($netPaid > 0) {
                Payment::create([
                    'fk_booking_id' => $detail->fk_booking_id,
                    'fk_booking_detail_id' => $detail->id,
                    'reference_id' => 'CNL-REF-'.strtoupper(Str::random(10)),
                    'payment_type' => PaymentType::REFUND->value,
                    'method' => 'cash',
                    'amount' => $netPaid,
                    'status' => PaymentStatus::SUCCESS->value,
                    'paid_at' => now(),
                ]);
            }
        });
    }

    private function getPolicy(BookingDetail $detail): array
    {
        $field = $detail->booking->field;

        return $this->refundRuleService->getPolicy(
            (int) $field->id,
            'cancel',
            Carbon::parse($detail->play_date.' '.$detail->start_play_time, config('app.timezone'))
        );
    }

    public function calculatePaymentTotals(BookingDetail $detail): int
    {
        $allPayments = Payment::query()
            ->where('fk_booking_id', $detail->fk_booking_id)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->get();

        $totalSessions = max(1, $detail->booking->details()->count());

        $globalPaid = $allPayments->whereNull('fk_booking_detail_id')
            ->whereIn('payment_type', [
                PaymentType::DOWN_PAYMENT->value,
                PaymentType::FINAL_PAYMENT->value,
            ])
            ->sum('amount') / $totalSessions;

        $specificPaid = $allPayments->where('fk_booking_detail_id', $detail->id)
            ->whereIn('payment_type', [
                PaymentType::DOWN_PAYMENT->value,
                PaymentType::FINAL_PAYMENT->value,
                PaymentType::RESCHEDULE_FEE->value,
            ])
            ->sum('amount');

        $alreadyRefunded = $allPayments->where('fk_booking_detail_id', $detail->id)
            ->where('payment_type', PaymentType::REFUND->value)
            ->sum('amount');

        return max(0, (int) round(($globalPaid + $specificPaid) - $alreadyRefunded));
    }
}
