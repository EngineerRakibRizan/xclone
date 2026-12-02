<?php

namespace App\Jobs;

use App\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param list<string> $lines */
    public function __construct(
        public ?int $networkId,
        public string $to,
        public string $subject,
        public string $heading,
        public array $lines,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}

    public function handle(Mailer $mailer): void
    {
        $mailer->send($this->networkId, $this->to, $this->subject, $this->heading, $this->lines, $this->actionLabel, $this->actionUrl);
    }
}
