<?php

namespace App\Notifications;

use App\Models\Laporan;
use Illuminate\Notifications\Notification;

class MobileReportNotification extends Notification
{
    public const EVENT_CREATED = 'mobile_report_created';

    public const EVENT_STATUS_CHANGED = 'mobile_report_status_changed';

    public function __construct(
        private readonly string $event,
        private readonly int $reportId,
        private readonly ?string $reportNumber,
        private readonly string $status,
    ) {
    }

    public static function notifyCreatedForMobileReport(Laporan $report): void
    {
        self::notifyOwner($report, self::EVENT_CREATED);
    }

    public static function notifyStatusChangedForMobileReport(Laporan $report): void
    {
        self::notifyOwner($report, self::EVENT_STATUS_CHANGED);
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        return [
            'event' => $this->event,
            'report_id' => $this->reportId,
            'report_number' => $this->reportNumber,
            'status' => $this->status,
            'message' => self::messageForStatus($this->status),
        ];
    }

    public static function messageForStatus(string $status): string
    {
        return match ($status) {
            'Menunggu Verifikasi' => 'Laporan Anda telah diterima dan menunggu verifikasi.',
            'Sedang Diproses' => 'Petugas sedang meninjau laporan Anda.',
            'Diproses' => 'Laporan Anda sedang ditindaklanjuti oleh petugas.',
            'Selesai' => 'Laporan Anda telah selesai ditangani.',
            'Ditolak' => 'Laporan Anda ditolak. Silakan periksa detail laporan untuk informasi lebih lanjut.',
            default => 'Status laporan Anda telah diperbarui.',
        };
    }

    private static function notifyOwner(Laporan $report, string $event): void
    {
        if ($report->id_pengguna === null || ! is_string($report->status_penanganan)) {
            return;
        }

        $owner = $report->pelapor;
        if ($owner === null || strtolower((string) $owner->role) !== 'pengguna') {
            return;
        }

        if ($event === self::EVENT_STATUS_CHANGED
            && ! $owner->notifications()
                ->where('type', self::class)
                ->where('data->event', self::EVENT_CREATED)
                ->where('data->report_id', (int) $report->id_laporan)
                ->exists()) {
            return;
        }

        $owner->notify(new self(
            $event,
            (int) $report->id_laporan,
            $report->nomor_laporan,
            $report->status_penanganan
        ));
    }
}
