<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Barber extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'branch_id',
        'specialty',
        'bio',
        'photo',
        'is_available',
    ];

    protected $casts = [
        'is_available' => 'boolean',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function queues()
    {
        return $this->hasMany(Queue::class);
    }

    public function todayQueues()
    {
        return $this->queues()->whereDate('created_at', today());
    }

    /**
     * Get count of pending/active queues to determine "fastest barber"
     */
    public function getPendingQueueCount(): int
    {
        return $this->queues()
            ->whereIn('status', ['active', 'called', 'pending'])
            ->whereDate('created_at', today())
            ->count();
    }

    /**
     * Jumlah pelanggan yang sudah dilayani hari ini (status completed/skipped).
     * Dipakai sebagai tie-breaker auto-assign: barber tersibuk
     * (paling banyak melayani) dihindari bila antrean sama banyak.
     */
    public function getTodayServedCount(): int
    {
        return $this->queues()
            ->whereIn('status', ['completed', 'skipped'])
            ->whereDate('created_at', today())
            ->count();
    }

    /**
     * Get rich queue stats for the take-queue barber selection page.
     * Returns:
     *   pending_count          — total queues still waiting (present + not present)
     *   present_count          — queues already checked in at the branch (called/active)
     *   not_present_count      — online queues awaiting check-in (pending)
     *   current_serving        — queue_number of the called queue (or null)
     *   estimated_wait_minutes — sum of remaining durations for each ahead queue
     */
    public function getQueueStats(): array
    {
        $queues = $this->queues()
            ->whereIn('status', ['active', 'called', 'pending'])
            ->whereDate('created_at', today())
            ->with('service')
            ->orderByRaw("CASE status WHEN 'called' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->get();

        $currentServing  = $queues->firstWhere('status', 'called')?->queue_number;
        $presentCount    = $queues->whereIn('status', ['called', 'active'])->count();
        $notPresentCount = $queues->where('status', 'pending')->count();
        $pendingCount    = $queues->count();

        // Estimate total wait: remaining time for active/called + full time for pending
        $waitMinutes = 0;
        foreach ($queues as $q) {
            $dur = (int) ($q->service?->duration_minutes ?? 30);
            if (in_array($q->status, ['called', 'active'])) {
                // Yang sedang dilayani: hitung dari saat DIPANGGIL (bukan check-in,
                // karena check-in bisa jauh lebih awal dan membuat estimasi terlalu optimis).
                $startedAt   = $q->called_at ?? $q->checked_in_at ?? $q->created_at;
                $elapsed     = (int) round(max(0, \Carbon\Carbon::parse($startedAt)->diffInMinutes(now())));
                $waitMinutes += (int) max(0, $dur - $elapsed);
            } else {
                $waitMinutes += $dur;
            }
        }

        return [
            'pending_count'          => $pendingCount,
            'present_count'          => $presentCount,
            'not_present_count'      => $notPresentCount,
            'current_serving'        => $currentServing,
            'estimated_wait_minutes' => (int) round($waitMinutes),
        ];
    }
}
