<?php

namespace App\Services;

use App\Jobs\SendPaymentReceiptJob;
use App\Mail\PaymentReceiptMail;
use App\Models\PaymentEmailLog;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PaymentReceiptService
{
    /**
     * Dispatch receipt email asynchronously (runs after database transaction commits).
     */
    public static function dispatchAfterCommit(Transaksi $transaksi, ?User $actor = null, bool $forceRetry = false): void
    {
        if ($transaksi->payment_status !== Transaksi::STATUS_VERIFIED) {
            return;
        }

        $trxId = (int) $transaksi->id;
        $actorId = $actor?->id;

        DB::afterCommit(function () use ($trxId, $actorId, $forceRetry) {
            try {
                SendPaymentReceiptJob::dispatch($trxId, $actorId, $forceRetry);
            } catch (\Throwable $e) {
                Log::error('Failed to dispatch SendPaymentReceiptJob', [
                    'transaksi_id' => $trxId,
                    'error'        => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * Send payment receipt email with idempotency lock via payment_email_logs unique constraint.
     * Never throws so payment status is never reverted or blocked by mail errors.
     */
    public function sendNow(Transaksi $transaksi, ?int $triggeredById = null, bool $forceRetry = false): ?PaymentEmailLog
    {
        if ($transaksi->payment_status !== Transaksi::STATUS_VERIFIED) {
            return null;
        }

        $transaksi->loadMissing(['prospek.user', 'prospek.prodi', 'verifier', 'bankAccount']);
        $recipientEmail = trim((string) ($transaksi->prospek?->email ?: $transaksi->prospek?->user?->email ?: ''));

        $log = DB::transaction(function () use ($transaksi, $recipientEmail, $triggeredById, $forceRetry) {
            $existing = PaymentEmailLog::where('transaksi_id', $transaksi->id)
                ->where('email_type', PaymentEmailLog::TYPE_RECEIPT)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->status === PaymentEmailLog::STATUS_SENT && !$forceRetry) {
                    return null; // Already sent automatically — do not send duplicate
                }

                if (!$forceRetry && $existing->status === PaymentEmailLog::STATUS_PENDING) {
                    return null;
                }

                $existing->update([
                    'recipient_email' => $recipientEmail ?: $existing->recipient_email,
                    'status'          => PaymentEmailLog::STATUS_PENDING,
                    'error_message'   => null,
                    'attempt_count'   => ((int) $existing->attempt_count) + 1,
                    'triggered_by'    => $triggeredById ?? $existing->triggered_by,
                ]);

                return $existing->fresh();
            }

            try {
                return PaymentEmailLog::create([
                    'transaksi_id'    => $transaksi->id,
                    'email_type'      => PaymentEmailLog::TYPE_RECEIPT,
                    'recipient_email' => $recipientEmail ?: null,
                    'status'          => PaymentEmailLog::STATUS_PENDING,
                    'attempt_count'   => 1,
                    'triggered_by'    => $triggeredById,
                ]);
            } catch (QueryException $e) {
                // Concurrent unique violation -> another process already claimed automatic send
                return null;
            }
        });

        if (!$log) {
            return PaymentEmailLog::where('transaksi_id', $transaksi->id)
                ->where('email_type', PaymentEmailLog::TYPE_RECEIPT)
                ->first();
        }

        if ($recipientEmail === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            $log->update([
                'status'        => PaymentEmailLog::STATUS_FAILED,
                'error_message' => 'Email calon mahasiswa belum tersedia atau tidak valid.',
            ]);
            return $log->fresh();
        }

        try {
            Mail::to($recipientEmail)->send(new PaymentReceiptMail($transaksi));

            $log->update([
                'status'        => PaymentEmailLog::STATUS_SENT,
                'error_message' => null,
                'sent_at'       => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Payment receipt email delivery failed', [
                'transaksi_id'    => $transaksi->id,
                'recipient_email' => $recipientEmail,
                'error'           => $e->getMessage(),
            ]);

            $log->update([
                'status'        => PaymentEmailLog::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);
        }

        return $log->fresh();
    }
}
