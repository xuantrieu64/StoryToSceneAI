<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionActivatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public readonly string $recipientName,
        public readonly string $planName,
        public readonly string $orderCode,
        public readonly int $amountPaid,
        public readonly int $receivedAmount,
        public readonly int $creditsAdded,
        public readonly int $totalPlanCredits,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly bool $isRenewal = false,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->isRenewal
                ? __('Gia hạn gói :plan thành công — :code', ['plan' => $this->planName, 'code' => $this->orderCode])
                : __('Kích hoạt gói :plan thành công — :code', ['plan' => $this->planName, 'code' => $this->orderCode]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscription-activated',
        );
    }
}
