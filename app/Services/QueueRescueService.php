<?php

namespace App\Services;

use App\Jobs\SendQueuePushNotification;
use App\Models\Barber;
use App\Models\Branch;
use App\Models\Queue;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Penyelamatan antrean yang dilewati.
 *
 * Alur bisnis:
 *  - Antrean yang dilewati (manual di loket maupun otomatis 5 menit) tidak
 *    langsung hangus. Customer punya jendela scan ulang.
 *  - Jendela = 60 menit sejak dilewati, TAPI tidak boleh melewati
 *    (jam tutup cabang − durasi layanan yang dipilih). Jika batas itu sudah
 *    lewat, antrean langsung hangus.
 *  - Customer scan QR cabang lagi → antrean dihidupkan kembali. Bila barber
 *    sedang tidak melayani siapa pun, langsung dipanggil; bila sedang sibuk,
 *    antrean diberi prioritas sehingga dipanggil tepat setelah pelanggan
 *    yang sedang dilayani selesai.
 */
class QueueRescueService
{
    /** Jendela penyelamatan maksimum (menit). */
    public const RESCUE_WINDOW_MINUTES = 60;

    /**
     * Hitung tenggat penyelamatan untuk sebuah antrean.
     *
     * @param  CarbonInterface  $skippedAt  waktu antrean dilewati
     */
    public function deadlineFor(?Branch $branch, ?Service $service, CarbonInterface $skippedAt): Carbon
    {
        $limit = Carbon::parse($skippedAt)->addMinutes(self::RESCUE_WINDOW_MINUTES);

        if ($branch?->close_time) {
            $close = Carbon::parse(Carbon::parse($skippedAt)->format('Y-m-d').' '.$branch->close_time);

            // Cabang buka lewat tengah malam (mis. 20:00–02:00): jam tutup
            // hari ini sudah lewat → tutup berikutnya jatuh besok.
            $overnight = $branch->open_time && $branch->close_time && $branch->open_time > $branch->close_time;
            if ($overnight && $close->lessThanOrEqualTo($skippedAt)) {
                $close->addDay();
            }

            // Scan ulang harus selesai sebelum cabang tutup → sisakan durasi layanan.
            $latest = $close->copy()->subMinutes((int) ($service?->duration_minutes ?? 30));

            if ($latest->lessThan($limit)) {
                $limit = $latest;
            }
        }

        return $limit;
    }

    /**
     * Tandai antrean dilewati + simpan tenggat penyelamatan + beri tahu customer
     * agar segera scan QR lagi.
     */
    public function markSkipped(Queue $queue, bool $notify = true): Queue
    {
        $queue->loadMissing(['branch', 'service']);

        $skippedAt = now();
        $deadline  = $this->deadlineFor($queue->branch, $queue->service, $skippedAt);

        // Di luar jam operasional (tutup − durasi sudah lewat), atau antrean yang
        // SUDAH pernah diselamatkan → tidak ada masa penyelamatan lagi, langsung hangus.
        $alreadyRescued = $queue->rescued_at !== null;
        $expiredNow = $alreadyRescued || $deadline->lessThanOrEqualTo($skippedAt);

        $queue->update([
            'status'          => $expiredNow ? Queue::STATUS_EXPIRED : Queue::STATUS_SKIPPED,
            'skipped_at'      => $skippedAt,
            'rescue_deadline' => $deadline,
            'expired_at'      => $expiredNow ? $skippedAt : null,
            'priority'        => 0,
        ]);

        // Walk-in tidak punya perangkat/akun customer → tidak perlu push.
        if ($notify && ! $queue->isGuest()) {
            // Jangan pernah menggagalkan aksi loket karena push bermasalah.
            try {
                Bus::dispatchSync(new SendQueuePushNotification($queue->id, $expiredNow ? 'hangus' : 'skipped'));
            } catch (\Throwable $e) {
                Log::warning('Push skipped failed (non-fatal)', ['queue_id' => $queue->id, 'error' => $e->getMessage()]);
            }
        }

        return $queue;
    }

    /**
     * Auto-skip antrean yang dipanggil >5 menit tanpa diselesaikan.
     * Mengembalikan jumlah antrean yang dilewati.
     */
    public function autoSkipCalled(): int
    {
        $queues = Queue::with(['branch', 'service'])
            ->where('status', Queue::STATUS_CALLED)
            ->where('called_at', '<=', now()->subMinutes(5))
            ->get();

        foreach ($queues as $queue) {
            // Notifikasi dikirim lewat queue worker (bisa banyak antrean sekaligus).
            $this->markSkipped($queue, notify: false);

            // Samakan dengan "Lewati" manual: pelanggan di belakang dapat pembaruan estimasi
            $this->notifyNear($queue);

            if (! $queue->isGuest()) {
                try {
                    SendQueuePushNotification::dispatch($queue->id, $queue->fresh()->status === Queue::STATUS_EXPIRED ? 'hangus' : 'skipped');
                } catch (\Throwable $e) {
                    Log::warning('Push auto-skip failed (non-fatal)', ['queue_id' => $queue->id, 'error' => $e->getMessage()]);
                }
            }
        }

        // Kursi kosong karena auto-skip: panggil antrean prioritas (jika ada).
        foreach ($queues->pluck('barber_id')->filter()->unique() as $barberId) {
            $this->autoCallPriority((int) $barberId);
        }

        return $queues->count();
    }

    /**
     * Hanguskan antrean yang jendela penyelamatannya sudah lewat.
     * Mengembalikan jumlah antrean yang hangus.
     */
    public function expireStale(): int
    {
        $stale = Queue::where('status', Queue::STATUS_SKIPPED)
            ->whereNotNull('rescue_deadline')
            ->where('rescue_deadline', '<=', now())
            ->get();

        foreach ($stale as $queue) {
            $queue->update([
                'status'     => Queue::STATUS_EXPIRED,
                'expired_at' => now(),
                'priority'   => 0,
            ]);

            if (! $queue->isGuest()) {
                try {
                    SendQueuePushNotification::dispatch($queue->id, 'hangus');
                } catch (\Throwable $e) {
                    Log::warning('Push hangus failed (non-fatal)', ['queue_id' => $queue->id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $stale->count();
    }

    /**
     * Selamatkan antrean yang dilewati (dipanggil saat customer scan QR lagi).
     *
     * @return array{0: Queue, 1: bool}  [antrean segar, langsung_dipanggil?]
     */
    public function rescue(Queue $queue): array
    {
        if (! $queue->canRescue()) {
            throw new \RuntimeException('Masa penyelamatan antrean sudah habis.');
        }

        return DB::transaction(function () use ($queue) {
            $queue->loadMissing(['branch', 'service']);

            $branch = $queue->branch;
            $barber = $queue->barber ?: $this->leastBusyBarber($branch?->id);

            // Barber sedang melayani orang lain? Kalau tidak, langsung dipanggil.
            $immediate = ! Queue::where('barber_id', $barber?->id)
                ->where('status', Queue::STATUS_CALLED)
                ->whereDate('created_at', today())
                ->exists();

            $queue->update([
                'status'          => $immediate ? Queue::STATUS_CALLED : Queue::STATUS_ACTIVE,
                'barber_id'       => $barber?->id,
                'priority'        => $immediate ? 0 : 1,
                'rescued_at'      => now(),
                'rescue_deadline' => null,
                'skipped_at'      => null,
                'checked_in_at'   => $queue->checked_in_at ?? now(),
                'called_at'       => $immediate ? now() : null,
            ]);

            $fresh = $queue->fresh(['barber', 'service', 'branch']);

            if (! $fresh->isGuest()) {
                try {
                    Bus::dispatchSync(new SendQueuePushNotification($fresh->id, 'rescued'));
                } catch (\Throwable $e) {
                    Log::warning('Push rescued failed (non-fatal)', ['queue_id' => $fresh->id, 'error' => $e->getMessage()]);
                }
            }

            // Pelanggan yang tergeser: perbarui estimasi + beri tahu.
            $this->notifyBumped($fresh);

            return [$fresh, $immediate];
        });
    }

    /**
     * Panggil otomatis antrean prioritas hasil penyelamatan begitu barber
     * tidak lagi melayani siapa pun.
     */
    public function autoCallPriority(?int $barberId): ?Queue
    {
        if (! $barberId) {
            return null;
        }

        $stillServing = Queue::where('barber_id', $barberId)
            ->where('status', Queue::STATUS_CALLED)
            ->whereDate('created_at', today())
            ->exists();

        if ($stillServing) {
            return null;
        }

        $next = Queue::where('barber_id', $barberId)
            ->where('status', Queue::STATUS_ACTIVE)
            ->where('priority', '>', 0)
            ->whereDate('created_at', today())
            ->orderByDesc('priority')
            ->orderBy('id')
            ->first();

        if (! $next) {
            return null;
        }

        $next->update([
            'status'    => Queue::STATUS_CALLED,
            'called_at' => now(),
            'priority'  => 0,
        ]);

        if (! $next->isGuest()) {
            try {
                Bus::dispatchSync(new SendQueuePushNotification($next->id, 'called'));
            } catch (\Throwable $e) {
                Log::warning('Push auto-call failed (non-fatal)', ['queue_id' => $next->id, 'error' => $e->getMessage()]);
            }
        }

        return $next;
    }

    /**
     * Beri tahu pelanggan yang posisinya tergeser karena antrean penyelamatan
     * menyerobot ke depan, lengkap dengan estimasi tunggu terbaru.
     */
    private function notifyBumped(Queue $rescued): void
    {
        if (! $rescued->barber_id) {
            return;
        }

        $waiting = Queue::where('barber_id', $rescued->barber_id)
            ->whereIn('status', [Queue::STATUS_ACTIVE, Queue::STATUS_PENDING])
            ->where('id', '!=', $rescued->id)
            ->whereDate('created_at', today())
            ->with('service')
            ->get();

        foreach ($waiting as $queue) {
            if ($queue->isGuest()) {
                continue;
            }
            $position = $queue->position_in_queue;
            $estimate = $queue->estimated_wait_minutes;

            try {
                Bus::dispatchSync(new SendQueuePushNotification(
                    $queue->id,
                    'bumped',
                    null,
                    $position,
                    $estimate,
                ));
            } catch (\Throwable $e) {
                Log::warning('Push bumped failed (non-fatal)', ['queue_id' => $queue->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Kirim push "segera giliran" bertingkat (3 → 2 → 1 di depan) ke antrean
     * yang turun level akibat perubahan $changed. Tiap level dikirim sekali
     * (notified_near_level); kegagalan push tidak menggagalkan aksi loket.
     *
     * Dipakai SAMA PERSIS oleh "Lewati" manual dan auto-skip 5 menit agar
     * pelanggan di belakang menerima pembaruan estimasi pada kedua jalur.
     */
    public function notifyNear(Queue $changed): void
    {
        try {
            foreach (Queue::newlyNear($changed) as [$candidate, $level]) {
                if ($candidate->isGuest()) {
                    continue;
                }
                $candidate->update(['notified_near_at' => now(), 'notified_near_level' => $level]);
                Bus::dispatchSync(new SendQueuePushNotification($candidate->id, 'near', $level));
            }
        } catch (\Throwable $e) {
            Log::warning('Push near failed (non-fatal)', [
                'queue_id' => $changed->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Barber paling cepat tersedia di cabang: estimasi tunggu (sisa layanan
     * berjalan + durasi antrean menunggu) paling kecil, tie-break id.
     */
    private function leastBusyBarber(?int $branchId): ?Barber
    {
        if (! $branchId) {
            return null;
        }

        return Barber::where('branch_id', $branchId)
            ->where('is_available', true)
            ->get()
            ->sortBy(fn(Barber $b) => [$b->getQueueStats()['estimated_wait_minutes'], $b->id])
            ->first();
    }
}
