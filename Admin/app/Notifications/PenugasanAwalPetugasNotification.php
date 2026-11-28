<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PenugasanAwalPetugasNotification extends Notification
{
    public function __construct(
        private readonly int $laporanId,
        private readonly ?string $nomorLaporan,
        private readonly string $waktuPenugasan,
    ) {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        return [
            'event' => 'initial_assignment',
            'report_id' => $this->laporanId,
            'report_number' => $this->nomorLaporan,
            'assigned_at' => $this->waktuPenugasan,
        ];
    }
}
