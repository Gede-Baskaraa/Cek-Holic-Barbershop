<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendQueuePushNotification;
use App\Models\Barber;
use App\Models\Branch;
use App\Models\Queue;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WalkinQueueController extends Controller
{
    /**
     * Show walk-in queue form
     */
    public function create(Request $request): View
    {
        $branches = Branch::where('is_active', true)->get();

        // Tanpa branch_id eksplisit: paksa pilih cabang dulu (jangan default
        // ke cabang pertama agar layanan/barber tidak aktif prematur).
        $selectedBranch = $request->filled('branch_id')
            ? Branch::findOrFail($request->branch_id)
            : null;

        // Dropdown hanya tampilkan cabang yang buka; cabang tutup yang
        // terpilih langsung (mis. via URL/bookmark) tetap bisa dibuka
        // dengan peringatan — simpan tetap ditolak oleh guard store().
        $openBranches = $branches->filter(fn(Branch $b) => $b->isOpen());

        $services = collect();
        $barbers  = collect();

        if ($selectedBranch) {
            $services = Service::where('branch_id', $selectedBranch->id)
                ->where('is_active', true)
                ->get();

            $barbers = Barber::where('branch_id', $selectedBranch->id)
                ->where('is_available', true)
                ->get()
                ->map(function ($barber) {
                    $barber->pending_count = $barber->getPendingQueueCount();
                    return $barber;
                })
                ->sortBy('pending_count')
                ->values();

            // Peringatan bila cabang tutup — form tetap tampil tapi simpan ditolak.
            if (! $selectedBranch->isOpen()) {
                session()->flash('warning', "Cabang {$selectedBranch->name} sedang tutup (jam {$selectedBranch->open_time}–{$selectedBranch->close_time}). Antrean walk-in baru tidak dapat disimpan.");
            }
        }

        return view('admin.queues.walkin', compact('branches', 'openBranches', 'selectedBranch', 'services', 'barbers'));
    }

    /**
     * Store a walk-in queue (no customer account needed)
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'branch_id'  => 'required|exists:branches,id',
            'service_id' => 'required|exists:services,id',
            'barber_id'  => 'nullable|exists:barbers,id',
            'guest_name' => 'required|string|max:100',
            'guest_phone'=> 'nullable|string|max:20|regex:/^[0-9+()\-\s]+$/',
            'notes'      => 'nullable|string|max:500',
        ], [
            'service_id.required' => 'Silakan pilih layanan terlebih dahulu.',
            'service_id.exists'   => 'Layanan yang dipilih tidak valid.',
            'barber_id.exists'    => 'Barber yang dipilih tidak valid.',
            'guest_name.required' => 'Nama pelanggan wajib diisi.',
            'guest_phone.regex'   => 'Nomor HP hanya boleh berisi angka, +, -, spasi, dan kurung.',
        ]);

        $branch  = Branch::findOrFail($request->branch_id);

        // Cabang tutup = tidak ada antrean baru (konsisten dengan guard customer).
        if (! $branch->isOpen()) {
            return back()->withInput()
                ->with('error', "Cabang {$branch->name} sedang tutup (jam {$branch->open_time}–{$branch->close_time}). Antrean walk-in tidak dapat dibuat.");
        }

        $service = Service::where('id', $request->service_id)
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        // Select or auto-assign barber (estimasi tunggu tercepat)
        if ($request->filled('barber_id')) {
            $barber = Barber::where('id', $request->barber_id)
                ->where('branch_id', $branch->id)
                ->where('is_available', true)
                ->firstOrFail();
        } else {
            $barber = Barber::where('branch_id', $branch->id)
                ->where('is_available', true)
                ->get()
                ->sortBy(fn($b) => [$b->getQueueStats()['estimated_wait_minutes'], $b->getTodayServedCount()])
                ->first();

            if (!$barber) {
                return back()->withInput()->with('error', 'Tidak ada barber yang tersedia saat ini.');
            }
        }

        // Aturan jam tutup: antrean walk-in juga harus selesai sebelum cabang tutup.
        Queue::expirePending();
        $window = app(\App\Services\QueueWindowService::class)->evaluate($branch, $barber, $service);
        if (! $window['ok']) {
            return back()->withInput()->with(
                'error',
                "Walk-in ditolak: {$window['reason']}. Pilih layanan lebih singkat atau barber lain."
            );
        }

        // Use or create a system "walk-in" user as placeholder for customer_id
        $guestUser = \App\Models\User::firstOrCreate(
            ['email' => 'walkin@system.local'],
            [
                'name'     => 'Walk-in Guest',
                'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                'role'     => 'customer',
            ]
        );

        $queue = null;
        \Illuminate\Support\Facades\DB::transaction(function () use (
            $branch, $barber, $service, $request, $guestUser, &$queue
        ) {
            $queueNumber = $branch->getNextQueueNumber();

            // Walk-in queue: auto-active (admin already validated at counter)
            $queue = Queue::create([
                'queue_number' => $queueNumber,
                'customer_id'  => $guestUser->id,
                'guest_name'   => trim($request->guest_name),
                'guest_phone'  => $request->guest_phone ? trim($request->guest_phone) : null,
                'barber_id'    => $barber->id,
                'service_id'   => $service->id,
                'branch_id'    => $branch->id,
                'status'       => Queue::STATUS_ACTIVE, // Auto-validated
                'notes'        => $request->notes,
                'checked_in_at'=> now(),
            ]);
        });

        // Beritahu admin lain: antrean walk-in baru (non-blokir bila push gagal)
        try {
            \Illuminate\Support\Facades\Bus::dispatchSync(new SendQueuePushNotification($queue->id, 'created'));
        } catch (\Throwable $e) {
            // Silent — notification failure should not block queue creation
        }

        return redirect()->route('admin.queues.manage', ['branch_id' => $branch->id])
            ->with('success', "✅ Antrean walk-in #{$queue->queue_number} untuk {$request->guest_name} berhasil dibuat dan otomatis tervalidasi.");
    }
}
