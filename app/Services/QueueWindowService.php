<?php

namespace App\Services;

use App\Models\Barber;
use App\Models\Branch;
use App\Models\Service;
use Carbon\Carbon;

/**
 * Jendela waktu penerimaan antrean.
 *
 * Antrean hanya diterima bila pelanggan masih mungkin diselesaikan sebelum
 * cabang tutup:
 *
 *     sekarang + estimasi tunggu barber + durasi layanan <= jam tutup − buffer
 *
 * Buffer kecil (5 menit) mencegah antrean "mepet tutup" yang pasti terpotong.
 * Aturan ini dipakai saat ambil antrean (customer) dan input walk-in (loket).
 */
class QueueWindowService
{
    /** Sisa waktu minimal sebelum tutup (menit). */
    public const CLOSING_BUFFER_MINUTES = 5;

    /** Jendela check-in standar untuk antrean pending (menit). */
    public const CHECKIN_WINDOW_MINUTES = 60;

    /**
     * Jam tutup cabang pada hari berjalan (mendukung buka lewat tengah malam).
     */
    public function closingAt(Branch $branch, ?Carbon $at = null): ?Carbon
    {
        if (! $branch->close_time) {
            return null;
        }

        $at ??= now();
        $close = Carbon::parse($at->format('Y-m-d').' '.$branch->close_time);

        $overnight = $branch->open_time && $branch->open_time > $branch->close_time;
        if ($overnight && $close->lessThanOrEqualTo($at)) {
            $close->addDay();
        }

        return $close;
    }

    /**
     * Estimasi tunggu (menit) untuk barber tertentu: sisa layanan yang sedang
     * berjalan + durasi penuh antrean yang menunggu.
     */
    public function estimatedWaitMinutes(Barber $barber): int
    {
        return (int) ($barber->getQueueStats()['estimated_wait_minutes'] ?? 0);
    }

    /**
     * Evaluasi apakah antrean masih layak diterima.
     *
     * @return array{ok: bool, wait: int, finish: Carbon, close: ?Carbon, reason: string}
     */
    public function evaluate(Branch $branch, Barber $barber, Service $service): array
    {
        $wait     = $this->estimatedWaitMinutes($barber);
        $duration = (int) ($service->duration_minutes ?? 30);
        $finish   = now()->addMinutes($wait + $duration);
        $close    = $this->closingAt($branch);

        if (! $close) {
            return ['ok' => true, 'wait' => $wait, 'finish' => $finish, 'close' => null, 'reason' => ''];
        }

        $limit = $close->copy()->subMinutes(self::CLOSING_BUFFER_MINUTES);
        $ok    = $finish->lessThanOrEqualTo($limit);

        return [
            'ok'     => $ok,
            'wait'   => $wait,
            'finish' => $finish,
            'close'  => $close,
            'reason' => $ok ? '' : sprintf(
                'estimasi selesai %s, sedangkan cabang tutup %s (buffer %d menit)',
                $finish->format('H:i'),
                $close->format('H:i'),
                self::CLOSING_BUFFER_MINUTES
            ),
        ];
    }

    /**
     * Batas check-in antrean pending: 60 menit, tetapi tidak melewati
     * (jam tutup − durasi layanan).
     */
    public function checkinDeadline(Branch $branch, Service $service): Carbon
    {
        $deadline = now()->addMinutes(self::CHECKIN_WINDOW_MINUTES);
        $close    = $this->closingAt($branch);

        if ($close) {
            $latest = $close->copy()->subMinutes((int) ($service->duration_minutes ?? 30));
            if ($latest->lessThan($deadline)) {
                $deadline = $latest;
            }
        }

        return $deadline;
    }
}
