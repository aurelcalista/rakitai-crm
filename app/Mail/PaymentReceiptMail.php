<?php

namespace App\Mail;

use App\Models\Transaksi;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Transaksi $transaksi
    ) {
        $this->transaksi->loadMissing(['prospek.prodi', 'verifier', 'bankAccount']);
    }

    public function envelope(): Envelope
    {
        $orderNo = $this->transaksi->order_id ?: ('TRX-' . $this->transaksi->id);

        return new Envelope(
            subject: "Bukti Pembayaran PMB UCIC - {$orderNo}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payment-receipt',
            with: [
                'transaksi' => $this->transaksi,
                'prospek'   => $this->transaksi->prospek,
            ],
        );
    }
}
