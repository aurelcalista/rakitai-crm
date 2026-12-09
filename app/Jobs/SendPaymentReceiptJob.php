<?php

namespace App\Jobs;

use App\Models\Transaksi;
use App\Services\PaymentReceiptService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendPaymentReceiptJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $transaksiId,
        public ?int $triggeredById = null,
        public bool $forceRetry = false,
    ) {
        $this->afterCommit();
    }

    public function handle(PaymentReceiptService $receiptService): void
    {
        $transaksi = Transaksi::with(['prospek.prodi', 'verifier', 'bankAccount'])->find($this->transaksiId);
        if (!$transaksi) {
            return;
        }

        $receiptService->sendNow($transaksi, $this->triggeredById, $this->forceRetry);
    }
}
