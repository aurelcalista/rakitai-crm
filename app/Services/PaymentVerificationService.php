<?php

namespace App\Services;

use App\Http\Controllers\Pmb\PmbPembayaranController;
use App\Models\ProspekTimeline;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentVerificationService
{
    public function __construct(
        protected MidtransService $midtransService
    ) {}

    /**
     * Unified, idempotent verification (Accept) handler for CS, HM, Admin, and SPV.
     *
     * Rules:
     * - Already verified transactions cannot be verified again (returns 'already_verified').
     * - Rejected or invalid transactions cannot be verified (returns 'invalid_status').
     * - Online gateway (MIDTRANS) transactions sync automatically with Midtrans API instead of manual force-accept.
     * - Offline / bank transfer transactions verify atomically inside DB::transaction + lockForUpdate,
     *   update prospek status/timeline, notify internal roles, and dispatch receipt email after commit.
     *
     * @return array{status: string, message: string}
     */
    public function verify(Transaksi $transaksi, User $actor): array
    {
        if ($transaksi->payment_status === Transaksi::STATUS_VERIFIED) {
            return [
                'status'  => 'already_verified',
                'message' => "Transaksi {$transaksi->order_id} sudah terverifikasi sebelumnya.",
            ];
        }

        if (!$transaksi->needsVerification()) {
            return [
                'status'  => 'invalid_status',
                'message' => "Transaksi {$transaksi->order_id} berstatus '{$transaksi->payment_status}' dan tidak dapat diverifikasi langsung.",
            ];
        }

        if (!$transaksi->prospek_id || (float) $transaksi->nominal < 0) {
            return [
                'status'  => 'invalid_data',
                'message' => 'Data transaksi atau nominal pembayaran tidak valid untuk diverifikasi.',
            ];
        }

        // Pembayaran online (Midtrans): konfirmasi otomatis dari gateway, bukan override manual
        if (strtoupper((string) $transaksi->metode_pembayaran) === 'MIDTRANS') {
            $synced = $this->midtransService->syncStatusFromMidtransApi((string) $transaksi->order_id);
            $fresh = $synced ?: $transaksi->fresh();

            if ($fresh && $fresh->payment_status === Transaksi::STATUS_VERIFIED) {
                return [
                    'status'  => 'verified',
                    'message' => "Pembayaran online {$fresh->order_id} berhasil disinkronkan dan terverifikasi otomatis.",
                ];
            }

            return [
                'status'  => 'gateway_pending',
                'message' => "Pembayaran Online {$transaksi->order_id} belum terkonfirmasi lunas oleh gateway pembayaran. Status akan otomatis terverifikasi setelah pembayaran selesai.",
            ];
        }

        $outcome = DB::transaction(function () use ($transaksi, $actor) {
            $locked = Transaksi::lockForUpdate()->findOrFail($transaksi->id);

            if ($locked->payment_status === Transaksi::STATUS_VERIFIED) {
                return 'already_verified';
            }

            if (!$locked->needsVerification()) {
                return 'invalid_status';
            }

            $oldStatus = $locked->payment_status;
            $locked->update([
                'payment_status'   => Transaksi::STATUS_VERIFIED,
                'verified_by'      => $actor->id,
                'verified_at'      => now(),
                'rejected_by'      => null,
                'rejected_at'      => null,
                'rejection_reason' => null,
            ]);

            $locked->recordStatusChange(
                $actor,
                $oldStatus,
                Transaksi::STATUS_VERIFIED,
                "Pembayaran diverifikasi oleh {$actor->name} ({$actor->role})."
            );

            MidtransService::closeSupersededPendingTransactions($locked);

            $prospek = $locked->prospek?->fresh('transaksis');
            $nominalText = 'Rp ' . number_format((float) $locked->nominal, 0, ',', '.');
            $verifierName = $actor->name;

            $isClosing = $prospek && (
                ProspekService::isClosingValid($prospek)
                || PmbPembayaranController::calculateRekap($prospek)['is_lunas']
            );

            if ($prospek) {
                if ($isClosing) {
                    $oldProspekStatus = $prospek->status;
                    $prospek->status = 'LUNAS';
                    $prospek->stage_number = 7;
                    $prospek->save();

                    ProspekTimeline::create([
                        'prospek_id'    => $prospek->id,
                        'user_id'       => $actor->id,
                        'title'         => 'Closing Terverifikasi',
                        'notes'         => "{$actor->role} {$verifierName} memverifikasi pembayaran. Transaksi {$locked->jenis} dinyatakan sah. Prospek dinyatakan LUNAS.",
                        'status_before' => $oldProspekStatus,
                        'status_after'  => 'LUNAS',
                        'time'          => now(),
                    ]);
                } else {
                    ProspekTimeline::create([
                        'prospek_id'    => $prospek->id,
                        'user_id'       => $actor->id,
                        'title'         => 'Pembayaran Diverifikasi',
                        'notes'         => "{$actor->role} {$verifierName} memverifikasi transaksi {$locked->jenis} ({$locked->order_id}) sebesar {$nominalText}.",
                        'status_before' => $prospek->status,
                        'status_after'  => $prospek->status,
                        'time'          => now(),
                    ]);
                }

                PaymentNotificationService::notifyAllRoles($locked, 'verified');

                $sales = $prospek->sales
                    ?? ($prospek->sales_id ? User::find($prospek->sales_id) : null)
                    ?? ($locked->user_id ? User::find($locked->user_id) : null)
                    ?? ($prospek->owner_id ? User::find($prospek->owner_id) : null);

                if ($isClosing && $sales) {
                    try {
                        app(TargetAchievementService::class)->checkAndNotifyTargetStatus($sales);
                    } catch (\Throwable $e) {
                        Log::warning('Gagal evaluasi target setelah verifikasi: ' . $e->getMessage());
                    }
                }
            }

            PaymentReceiptService::dispatchAfterCommit($locked, $actor);

            return 'verified';
        });

        if ($outcome === 'already_verified') {
            return [
                'status'  => 'already_verified',
                'message' => "Transaksi {$transaksi->order_id} sudah terverifikasi sebelumnya.",
            ];
        }

        if ($outcome === 'invalid_status') {
            return [
                'status'  => 'invalid_status',
                'message' => "Transaksi {$transaksi->order_id} tidak memenuhi syarat untuk diverifikasi.",
            ];
        }

        return [
            'status'  => 'verified',
            'message' => "Transaksi {$transaksi->order_id} berhasil diverifikasi.",
        ];
    }
}
