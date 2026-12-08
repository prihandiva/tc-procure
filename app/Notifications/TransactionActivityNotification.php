<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class TransactionActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    /**
     * @param  array<int, string>  $lines
     * @param  array<string, string>  $details
     */
    public function __construct(
        public string $eventType,
        public string $subjectLine,
        public string $headline,
        public array $lines = [],
        public array $details = [],
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = isset($notifiable->name) && is_string($notifiable->name)
            ? $notifiable->name
            : 'Pengguna TC-Procure';

        $mail = (new MailMessage)
            ->subject($this->subjectLine)
            ->greeting("Halo {$recipientName},")
            ->line($this->headline);

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        if ($this->details !== []) {
            $detailBullets = collect($this->details)
                ->map(fn (string $value, string $label) => "• {$label}: {$value}")
                ->implode("\n");

            $mail->line($detailBullets);
        }

        if ($this->actionLabel && $this->actionUrl) {
            $mail->action($this->actionLabel, $this->actionUrl);
        }

        return $mail->salutation("Salam,\nTim Pengadaan TC-Procure");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Gagal memproses pengiriman notifikasi email pada queue.', [
            'event_type' => $this->eventType,
            'subject' => $this->subjectLine,
            'error' => $exception->getMessage(),
        ]);
    }
}
