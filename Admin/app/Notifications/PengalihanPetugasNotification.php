<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PengalihanPetugasNotification extends Notification
{
    public function __construct(
        private readonly int $laporanId,
        private readonly ?string $nomorLaporan,
        private readonly string $waktuPengalihan,
        private readonly string $recipientContext,
    ) {
        if (! in_array($recipientContext, ['received', 'transferred'], true)) {
            throw new \InvalidArgumentException('Konteks penerima notifikasi pengalihan tidak valid.');
        }
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        return [
            'event' => 'assignment_transferred',
            'report_id' => $this->laporanId,
            'report_number' => $this->nomorLaporan,
            'transferred_at' => $this->waktuPengalihan,
            'recipient_context' => $this->recipientContext,
        ];
    }
}
