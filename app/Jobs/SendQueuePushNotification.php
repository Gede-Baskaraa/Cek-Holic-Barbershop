<?php

namespace App\Jobs;

use App\Models\Queue;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendQueuePushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(
        private readonly int    $queueId,
        private readonly string $event,  // 'created'|'called'|'active'|'completed'|'skipped'|'near'|'rescued'|'bumped'|'hangus'|'cancelled'
        private readonly ?int   $nearLevel = null,  // level antrean di depan (untuk event 'near')
        private readonly ?int   $position  = null,  // posisi terbaru (untuk event 'bumped')
        private readonly ?int   $estimate  = null,  // estimasi tunggu menit (untuk event 'bumped')
    ) {}

    public function handle(WebPushService $pushService): void
    {
        $queue = Queue::with(['customer', 'barber', 'branch', 'service'])->find($this->queueId);

        if (! $queue) {
            Log::warning('Push notification: queue not found', ['queue_id' => $this->queueId]);
            return;
        }

        // ── Web Push title & body ──────────────────────────────────────────
        $barberName = $queue->barber?->name ?? 'barber kami';
        $branchName = $queue->branch?->name ?? 'HOLIC Barbershop';
        [$title, $body] = match($this->event) {
            'created' => [
                'Antrean Baru Masuk',
                "Antrean {$queue->queue_number} ({$queue->customer_name}) di {$branchName}.",
            ],
            'called' => [
                'Nomor Anda Dipanggil!',
                "Antrean {$queue->queue_number} — Segera ke kursi {$barberName}.",
            ],
            'active' => [
                'Check-in Berhasil!',
                "Antrean {$queue->queue_number} di {$branchName} aktif. Silakan tunggu dipanggil.",
            ],
            'completed' => [
                'Layanan Selesai',
                "Terima kasih telah mengunjungi {$branchName}! Sampai jumpa lagi.",
            ],
            'skipped' => [
                'Antrean Dilewati — Segera Scan Ulang',
                $queue->rescue_deadline
                    ? "Antrean {$queue->queue_number} Anda dilewati. Scan QR di loket {$branchName} sebelum "
                        . $queue->rescue_deadline->translatedFormat('H:i')
                        . ' untuk menyelamatkan antrean Anda. Lewat dari itu antrean hangus.'
                    : "Antrean {$queue->queue_number} Anda dilewati. Silakan hubungi petugas.",
            ],
            'rescued' => [
                'Antrean Anda Diselamatkan!',
                "Antrean {$queue->queue_number} aktif kembali. "
                    . ($queue->status === 'called'
                        ? "Segera ke kursi {$barberName}."
                        : "Anda dipanggil tepat setelah pelanggan yang sedang dilayani selesai."),
            ],
            'bumped' => [
                'Estimasi Antrean Diperbarui',
                "Posisi antrean {$queue->queue_number} kini ke-".($this->position ?? '-')
                    . ', estimasi tunggu ±'.($this->estimate ?? 0).' menit. '
                    . 'Ada antrean yang diselamatkan dan diprioritaskan.',
            ],
            'hangus' => [
                'Antrean Hangus',
                "Batas waktu penyelamatan antrean {$queue->queue_number} sudah lewat. "
                    . 'Silakan ambil antrean baru bila masih ingin dilayani.',
            ],
            'cancelled' => [
                'Antrean Dibatalkan',
                "Antrean {$queue->queue_number} di {$branchName} telah dibatalkan oleh petugas.",
            ],
            'near' => [
                'Sebentar Lagi Giliran Anda!',
                $this->nearLevel === 1
                    ? "Tinggal 1 antrean lagi sebelum {$queue->queue_number}. Segera ke kursi {$barberName}."
                    : "Tinggal {$this->nearLevel} antrean lagi sebelum {$queue->queue_number}. Bersiap ke kursi {$barberName}.",
            ],
            default => ['HOLIC Barbershop', "Status antrean Anda berubah: {$queue->status_label}"],
        };

        // ── Send Web Push (online customers only) ─────────────────────────
        if ($queue->customer_id) {
            try {
                $pushService->sendToUser(
                    userId: $queue->customer_id,
                    title:  $title,
                    body:   $body,
                    data:   [
                        'url'          => route('customer.queue.status', $queue->id),
                        'queue_number' => $queue->queue_number,
                        'event'        => $this->event,
                    ],
                );
            } catch (\Throwable $e) {
                Log::warning('Web Push failed (non-fatal)', ['error' => $e->getMessage()]);
            }
        }

        // ── Antrean baru → beritahu semua admin (agar popup subscribe ada gunanya)
        if ($this->event === 'created') {
            $adminIds = \App\Models\User::where('role', 'admin')->pluck('id');
            foreach ($adminIds as $adminId) {
                try {
                    $pushService->sendToUser(
                        userId: $adminId,
                        title:  $title,
                        body:   $body,
                        data:   [
                            'url'          => route('admin.queues.manage', ['branch_id' => $queue->branch_id]),
                            'queue_number' => $queue->queue_number,
                            'event'        => $this->event,
                        ],
                    );
                } catch (\Throwable $e) {
                    Log::warning('Web Push admin failed (non-fatal)', ['error' => $e->getMessage()]);
                }
            }
        }

    }

    public function failed(\Throwable $e): void
    {
        Log::error('Push notification job failed', [
            'queue_id' => $this->queueId,
            'event'    => $this->event,
            'error'    => $e->getMessage(),
        ]);
    }
}
