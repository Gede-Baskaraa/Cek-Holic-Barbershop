<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\Branch;
use App\Models\Queue;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class QueueController extends Controller
{
    /**
     * Customer dashboard — show active queue or branch selection
     */
    public function dashboard(): View
    {
        Queue::expirePending();

        $user = Auth::user();

        // Antrean yang dilewati tapi masih bisa diselamatkan (scan QR ulang)
        $rescue = app(\App\Services\QueueRescueService::class);
        $rescue->expireStale();

        // Get all active queues for this customer across all branches
        $activeQueues = Queue::with(['branch', 'barber', 'service'])
            ->where('customer_id', $user->id)
            ->whereIn('status', ['pending', 'active', 'called'])
            ->whereDate('created_at', today())
            ->get();

        $rescueQueues = Queue::with(['branch', 'barber', 'service'])
            ->where('customer_id', $user->id)
            ->where('status', Queue::STATUS_SKIPPED)
            ->whereDate('created_at', today())
            ->whereNotNull('rescue_deadline')
            ->where('rescue_deadline', '>', now())
            ->orderBy('rescue_deadline')
            ->get();

        $branches = Branch::where('is_active', true)
            ->with(['barbers' => fn($q) => $q->where('is_available', true)])
            ->get()
            ->map(function (Branch $branch) {
                $barberSummaries = $this->mapAvailableBarbers($branch->barbers);

                $branch->present_count          = $barberSummaries->sum('present_count');
                $branch->not_present_count      = $barberSummaries->sum('not_present_count');
                $branch->total_active_count     = $branch->present_count + $branch->not_present_count;
                $branch->available_barber_count = $barberSummaries->count();
                $branch->fastest_wait_minutes   = $barberSummaries->isNotEmpty()
                    ? (int) $barberSummaries->min('estimated_wait_minutes')
                    : null;
                $branch->barber_summaries       = $barberSummaries;

                return $branch;
            });

        return view('customer.dashboard', compact('activeQueues', 'rescueQueues', 'branches'));
    }

    /**
     * Show form to take a queue at a specific branch
     */
    public function take(Branch $branch): View|RedirectResponse
    {
        abort_unless($branch->is_active, 404);
        if (! $branch->isOpen()) {
            return redirect()->route('customer.dashboard')
                ->with('error', "Cabang {$branch->name} sedang tutup (jam operasional {$branch->open_time}–{$branch->close_time}). Silakan kembali saat jam operasional.");
        }
        $user = Auth::user();

        Queue::expirePending();

        // Check for existing active queue at this branch
        $existingQueue = $user->activeQueue($branch->id);
        if ($existingQueue) {
            return redirect()->route('customer.queue.status', $existingQueue)
                ->with('info', 'Anda sudah memiliki antrean aktif di cabang ini.');
        }

        $services = Service::where('branch_id', $branch->id)
            ->where('is_active', true)
            ->get();

        $barbers = $this->mapAvailableBarbers(
            Barber::query()
                ->where('branch_id', $branch->id)
                ->where('is_available', true)
                ->get()
        );

        // Info jendela waktu: dipakai UI untuk menandai barber yang antreannya
        // tidak akan selesai sebelum cabang tutup.
        $windowSvc   = app(\App\Services\QueueWindowService::class);
        $closeAt     = $windowSvc->closingAt($branch);
        $barberWaits = $barbers->mapWithKeys(fn($b) => [$b->id => (int) $b->estimated_wait_minutes]);

        return view('customer.queue.take', compact(
            'branch', 'services', 'barbers', 'closeAt', 'barberWaits'
        ) + ['closingBuffer' => \App\Services\QueueWindowService::CLOSING_BUFFER_MINUTES]);
    }

    /**
     * Lengkapi setiap barber dengan statistik antrean hari ini dan urutkan
     * sesuai aturan auto-assign (estimasi tunggu tercepat, lalu paling sedikit melayani).
     */
    private function mapAvailableBarbers($barbers)
    {
        return $barbers
            ->map(function (Barber $barber) {
                $stats = $barber->getQueueStats();
                $barber->pending_count          = $stats['pending_count'];
                $barber->present_count          = $stats['present_count'];
                $barber->not_present_count      = $stats['not_present_count'];
                $barber->current_serving        = $stats['current_serving'];
                $barber->estimated_wait_minutes = $stats['estimated_wait_minutes'];
                $barber->today_served_count     = $barber->getTodayServedCount();
                return $barber;
            })
            ->sortBy(fn($b) => [$b->estimated_wait_minutes, $b->today_served_count])
            ->values();
    }

    /**
     * Store a new queue
     */
    public function store(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->is_active, 404);
        if (! $branch->isOpen()) {
            return redirect()->route('customer.dashboard')
                ->with('error', "Cabang {$branch->name} sedang tutup (jam operasional {$branch->open_time}–{$branch->close_time}). Silakan kembali saat jam operasional.");
        }
        $user = Auth::user();

        // Prevent double queue
        $existingQueue = $user->activeQueue($branch->id);
        if ($existingQueue) {
            return redirect()->route('customer.queue.status', $existingQueue)
                ->with('info', 'Anda sudah memiliki antrean aktif di cabang ini.');
        }

        $request->validate([
            'service_id' => 'required|exists:services,id',
            'barber_id'  => 'nullable|exists:barbers,id',
            'notes'      => 'nullable|string|max:500',
        ], [
            'service_id.required' => 'Silakan pilih layanan terlebih dahulu.',
            'service_id.exists'   => 'Layanan yang dipilih tidak valid.',
            'barber_id.exists'    => 'Barber yang dipilih tidak valid.',
        ]);

        // Validate service belongs to this branch
        $service = Service::where('id', $request->service_id)
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        Queue::expirePending();

        // Select barber: manual or auto (paling cepat selesai)
        if ($request->filled('barber_id')) {
            $barber = Barber::where('id', $request->barber_id)
                ->where('branch_id', $branch->id)
                ->where('is_available', true)
                ->firstOrFail();
        } else {
            // Auto-assign berdasarkan ESTIMASI TUNGGU (bukan jumlah antrean):
            // barber dengan 1 antrean panjang bisa lebih lama dari barber
            // dengan 2 antrean pendek. Tie-break: paling sedikit melayani.
            $barber = Barber::query()
                ->where('branch_id', $branch->id)
                ->where('is_available', true)
                ->get()
                ->sortBy(fn($b) => [$b->getQueueStats()['estimated_wait_minutes'], $b->getTodayServedCount()])
                ->first();

            if (!$barber) {
                return back()->with('error', 'Tidak ada barber yang tersedia saat ini.');
            }
        }

        // Aturan jam tutup: antrean hanya diterima bila estimasi selesai
        // (tunggu + durasi layanan) masih sebelum cabang tutup.
        $window = app(\App\Services\QueueWindowService::class)->evaluate($branch, $barber, $service);
        if (! $window['ok']) {
            return back()->withInput()->with(
                'error',
                "Tidak bisa mengambil antrean di {$branch->name}: {$window['reason']}. "
                . 'Pilih layanan yang lebih singkat, barber lain, atau datang lagi besok.'
            );
        }

        $queueNumber = null;
        $queue = null;

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $user, $branch, $barber, $service, $request, &$queueNumber, &$queue
        ) {
            $queueNumber = $branch->getNextQueueNumber();

            $queue = Queue::create([
                'queue_number' => $queueNumber,
                'customer_id'  => $user->id,
                'barber_id'    => $barber->id,
                'service_id'   => $service->id,
                'branch_id'    => $branch->id,
                'status'       => Queue::STATUS_PENDING,
                'notes'        => $request->notes,
                'expired_at'   => app(\App\Services\QueueWindowService::class)->checkinDeadline($branch, $service),
            ]);
        });

        // Beritahu admin: antrean baru masuk (non-blokir bila push gagal)
        try {
            \Illuminate\Support\Facades\Bus::dispatchSync(new \App\Jobs\SendQueuePushNotification($queue->id, 'created'));
        } catch (\Throwable $e) {
            // Silent — notification failure should not block queue creation
        }

        return redirect()->route('customer.queue.status', $queue)
            ->with('success', "Antrean berhasil dibuat! Nomor antrean Anda: {$queueNumber}");
    }

    /**
     * Show queue status page (with auto-polling)
     */
    public function status(Queue $queue): View
    {
        // Ensure the queue belongs to the authenticated user
        if ($queue->customer_id !== Auth::id()) {
            abort(403);
        }

        Queue::expirePending();

        $queue->load(['branch', 'barber', 'service']);

        // Antrean di depan — sudah memperhitungkan prioritas hasil penyelamatan
        $aheadQueues  = $queue->queuesAhead();
        $queuesAhead  = $aheadQueues->whereIn('status', ['active', 'called'])->count();
        $pendingAhead = $aheadQueues->where('status', 'pending')->count();
        $waitMinutes  = $queue->estimated_wait_minutes;

        // Currently serving queue number at same barber
        $currentServing = Queue::where('barber_id', $queue->barber_id)
            ->whereIn('status', ['called', 'active'])
            ->whereDate('created_at', today())
            ->orderBy('id', 'asc')
            ->value('queue_number');

        return view('customer.queue.status', compact('queue', 'queuesAhead', 'pendingAhead', 'waitMinutes', 'currentServing'));
    }

    /**
     * AJAX: Poll queue status for real-time updates
     */
    public function poll(Queue $queue): JsonResponse
    {
        if ($queue->customer_id !== Auth::id()) {
            abort(403);
        }

        Queue::expirePending();
        $queue->refresh();
        $queue->load(['barber', 'service']);

        // Antrean di depan & estimasi — sadar prioritas hasil penyelamatan
        $aheadQueues  = $queue->queuesAhead();
        $queuesAhead  = $aheadQueues->whereIn('status', ['active', 'called'])->count();
        $pendingAhead = $aheadQueues->where('status', 'pending')->count();

        $waitMinutes = $queue->estimated_wait_minutes;

        $position = $queue->position_in_queue;

        $currentServing = Queue::where('barber_id', $queue->barber_id)
            ->whereIn('status', ['called', 'active'])
            ->whereDate('created_at', today())
            ->orderBy('id', 'asc')
            ->value('queue_number');

        return response()->json([
            'status'          => $queue->status,
            'status_label'    => $queue->status_label,
            'queues_ahead'    => $queuesAhead,
            'pending_ahead'   => $pendingAhead,
            'ahead_count'     => $queuesAhead + $pendingAhead,
            'wait_minutes'    => $waitMinutes,
            'position'        => $position,
            'current_serving' => $currentServing,
            'called_at'       => $queue->called_at?->toIso8601String(),
            'completed_at'    => $queue->completed_at?->toIso8601String(),
            'near_level'      => $queue->notified_near_level,
        ]);
    }

    /**
     * Show queue history for the authenticated customer
     */
    public function history(Request $request): View
    {
        $user = Auth::user();

        $query = Queue::with(['branch', 'barber', 'service'])
            ->where('customer_id', $user->id)
            ->whereIn('status', ['completed', 'skipped', 'expired', 'cancelled'])
            // Tiebreaker id: created_at bisa kembar (seed/import detik sama) —
            // tanpa ini urutan antar-query tidak deterministik, baris bocor ke 2 halaman
            ->orderBy('queues.created_at', 'desc')
            ->orderBy('queues.id', 'desc');

        if ($request->filled('status') && in_array($request->status, ['completed', 'skipped', 'expired', 'cancelled'], true)) {
            $query->where('queues.status', $request->status);
        }

        $histories = $query->paginate(10)->withQueryString();

        return view('customer.queue.history', compact('histories'));
    }

    public function scanCheckin(Request $request, Branch $branch): RedirectResponse
    {
        Queue::expirePending();

        // QR cabang berputar tiap 60 detik — tolak token basi/palsu agar
        // foto QR tidak bisa dipakai check-in jarak jauh di lain waktu.
        $token = $request->query('t', '');
        if (! self::checkinTokenValid($branch->id, $token)) {
            return redirect()->route('customer.dashboard')
                ->with('error', 'QR sudah kedaluwarsa. Minta loket menampilkan QR terbaru lalu scan ulang.');
        }

        $user = Auth::user();

        // Find today's pending queue at this branch
        $queue = Queue::where('customer_id', $user->id)
            ->where('branch_id', $branch->id)
            ->where('status', Queue::STATUS_PENDING)
            ->whereDate('created_at', today())
            ->latest()
            ->first();

        if (! $queue) {
            // Check if already validated today
            $activeQueue = Queue::where('customer_id', $user->id)
                ->where('branch_id', $branch->id)
                ->whereIn('status', [Queue::STATUS_ACTIVE, Queue::STATUS_CALLED])
                ->whereDate('created_at', today())
                ->first();

            if ($activeQueue) {
                return redirect()->route('customer.queue.status', $activeQueue)
                    ->with('info', '✅ Anda sudah tervalidasi. Silakan tunggu dipanggil.');
            }

            // Antrean yang dilewati bisa diselamatkan dengan scan ulang selama
            // belum lewat tenggat (60 menit / sebelum cabang tutup − durasi layanan).
            $rescue = app(\App\Services\QueueRescueService::class);
            $rescue->expireStale();

            $skipped = Queue::where('customer_id', $user->id)
                ->where('branch_id', $branch->id)
                ->where('status', Queue::STATUS_SKIPPED)
                ->whereDate('created_at', today())
                ->orderByDesc('id')
                ->first();

            if ($skipped) {
                if (! $skipped->canRescue()) {
                    return redirect()->route('customer.dashboard')
                        ->with('error', "Masa penyelamatan antrean {$skipped->queue_number} sudah habis — antrean hangus. Silakan ambil antrean baru.");
                }

                [$rescued, $immediate] = $rescue->rescue($skipped);

                return redirect()->route('customer.queue.status', $rescued)->with(
                    'success',
                    $immediate
                        ? "✅ Antrean {$rescued->queue_number} diselamatkan! Anda langsung dipanggil ke kursi {$rescued->barber?->name}."
                        : "✅ Antrean {$rescued->queue_number} diselamatkan! Anda akan dipanggil tepat setelah pelanggan yang sedang dilayani selesai."
                );
            }
            return redirect()->route('customer.dashboard')
                ->with('error', "Tidak ada antrean aktif di cabang {$branch->name} hari ini. Silakan ambil antrean terlebih dahulu.");
        }

        // Auto validate
        $queue->update([
            'status'        => Queue::STATUS_ACTIVE,
            'checked_in_at' => now(),
        ]);

        // Send push notification (confirmed check-in)
        try {
            \Illuminate\Support\Facades\Bus::dispatchSync(new \App\Jobs\SendQueuePushNotification($queue->id, 'active'));
        } catch (\Throwable $e) {
            // Silent — notification failure should not block check-in
        }

        return redirect()->route('customer.queue.status', $queue)
            ->with('success', "✅ Check-in berhasil di {$branch->name}! Nomor antrean Anda: {$queue->queue_number}. Silakan tunggu dipanggil.");
    }

    /**
     * Token QR check-in cabang: acak per 60 detik per cabang (CACHE_STORE).
     * Toleransi slot sebelumnya (≤90 dtk) agar scan di detik peralihan lolos.
     */
    public static function checkinToken(int $branchId, ?int $slot = null): string
    {
        $slot ??= intdiv(time(), 60);
        $key = "checkin-qr:{$branchId}:{$slot}";
        $token = \Illuminate\Support\Facades\Cache::get($key);
        if (! $token) {
            $token = bin2hex(random_bytes(8));
            \Illuminate\Support\Facades\Cache::put($key, $token, 120);
        }
        return $token;
    }

    public static function checkinTokenValid(int $branchId, string $token): bool
    {
        if ($token === '') {
            return false;
        }
        $slot = intdiv(time(), 60);
        return hash_equals(self::checkinToken($branchId, $slot), $token)
            || hash_equals(self::checkinToken($branchId, $slot - 1), $token);
    }
}
