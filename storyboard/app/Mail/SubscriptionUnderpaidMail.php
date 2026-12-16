<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionUnderpaidMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public readonly string $recipientName,
        public readonly string $planName,
        public readonly string $orderCode,
        public readonly int $expectedAmount,
        public readonly int $receivedAmount,
        public readonly int $shortfallAmount,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Giao dịch :code chuyển khoản thiếu tiền', ['code' => $this->orderCode]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscription-underpaid',
        );
    }
}
