{{-- Modal scanner QR check-in + logika kamera (dipakai dashboard & status customer) --}}
{{-- Ditempatkan di stack 'modals' agar berada DI LUAR #live-content: layout
     me-refresh #live-content tiap 8 detik, jadi modal di dalamnya akan terhapus. --}}
@push('modals')
<div id="qr-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <div>
                <h3 class="font-bold text-gray-900">Scan QR Check-in</h3>
                <p class="text-xs text-gray-400 mt-0.5">Arahkan kamera ke QR di loket barbershop</p>
            </div>
            <button onclick="closeQrScanner()" class="w-8 h-8 rounded-lg bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition-colors">
                <svg class="w-4 h-4 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-4">
            <div id="qr-reader" class="rounded-xl overflow-hidden"></div>
            <p id="qr-status" class="text-center text-sm text-gray-500 mt-3">Menginisialisasi kamera...</p>
            <p id="qr-error" class="hidden text-center text-xs font-semibold text-red-600 mt-2"></p>
            {{-- Fallback: coba lagi + upload foto QR (muncul saat kamera gagal) --}}
            <div id="qr-fallback" class="hidden mt-3 space-y-2">
                <button id="qr-retry" type="button" onclick="retryQrCamera()"
                        class="hidden w-full py-2.5 rounded-xl bg-gray-900 text-white text-sm font-bold hover:bg-gray-800 transition-colors">
                    🔄 Coba Lagi
                </button>
                <label class="w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-gray-200 text-gray-700 text-sm font-semibold hover:bg-gray-50 transition-colors cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    Upload Foto QR
                    <input type="file" accept="image/*" class="hidden" onchange="handleQrFile(this)">
                </label>
            </div>
        </div>
    </div>
</div>
@endpush

@push('scripts')
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
// Pesan error yang tidak hilang saat kamera di-restart
function qrError(msg) {
    const el = document.getElementById('qr-error');
    el.textContent = msg;
    el.classList.remove('hidden');
}
function clearQrError() {
    const el = document.getElementById('qr-error');
    el.textContent = '';
    el.classList.add('hidden');
}

let html5QrCode = null;
let qrBusy = false;

function openQrScanner() {
    const modal = document.getElementById('qr-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    clearQrError();
    document.getElementById('qr-status').textContent = 'Menyiapkan kamera...';
    hideQrFallback();

    // Kamera browser hanya diizinkan pada HTTPS atau localhost.
    if (!window.isSecureContext) {
        document.getElementById('qr-status').innerHTML =
            '⚠️ Browser memblokir kamera karena koneksi tidak aman.<br>' +
            'Buka aplikasi via <strong>https://</strong> atau <strong>http://localhost:8000</strong>, ' +
            'atau gunakan <strong>Upload Foto QR</strong> di bawah.';
        showQrFallback();
        return;
    }

    startQrCamera();
}

// Mulai / memulai ulang kamera tanpa menutup modal.
async function startQrCamera() {
    if (!window.isSecureContext) return;

    // Bersihkan instance lama agar start ulang tidak bentrok di elemen yang sama.
    if (html5QrCode) {
        try { await html5QrCode.stop(); } catch (e) { /* sudah berhenti */ }
        html5QrCode = null;
    }
    const reader = document.getElementById('qr-reader');
    if (reader) reader.innerHTML = '';

    html5QrCode = new Html5Qrcode('qr-reader');

    document.getElementById('qr-status').textContent = 'Menginisialisasi kamera...';
    hideQrFallback();
    qrBusy = false;

    const config = { fps: 10, qrbox: { width: 240, height: 240 } };

    html5QrCode.start(
        { facingMode: 'environment' },
        config,
        (decodedText) => {
            if (qrBusy) return;      // abaikan decode ganda
            qrBusy = true;
            if (html5QrCode) html5QrCode.stop().catch(() => {});
            handleQrDecoded(decodedText);
        },
        () => { /* error frame — normal saat memindai */ }
    ).then(() => {
        document.getElementById('qr-status').textContent = 'Scan QR yang ada di loket barbershop';
    }).catch((err) => {
        const name = (err && err.name) || '';
        let msg;
        if (name === 'NotAllowedError') {
            msg = '⚠️ Izin kamera ditolak. Ketuk ikon 🔒/🎥 di address bar → izinkan kamera → tekan Coba Lagi.';
        } else if (name === 'NotFoundError' || name === 'OverconstrainedError') {
            msg = '⚠️ Tidak ada kamera yang ditemukan di perangkat ini. Gunakan Upload Foto QR di bawah.';
        } else if (name === 'NotReadableError') {
            msg = '⚠️ Kamera sedang dipakai aplikasi lain (Zoom/Meet/dll). Tutup aplikasi itu → Coba Lagi.';
        } else if (name === 'NotSupportedError') {
            msg = '⚠️ Browser tidak mendukung akses kamera. Gunakan Chrome/Edge/Safari terbaru atau Upload Foto QR.';
        } else {
            msg = '⚠️ Kamera tidak dapat dibuka (' + (err && err.message ? err.message : err) + '). Coba lagi atau gunakan Upload Foto QR.';
        }
        document.getElementById('qr-status').innerHTML = msg;
        showQrFallback();
    });
}

// --- Fallback: scan dari file foto + tombol coba lagi ---
function showQrFallback() {
    document.getElementById('qr-fallback').classList.remove('hidden');
    document.getElementById('qr-retry').classList.remove('hidden');
}
function hideQrFallback() {
    document.getElementById('qr-fallback').classList.add('hidden');
    document.getElementById('qr-retry').classList.add('hidden');
}
function retryQrCamera() {
    document.getElementById('qr-retry').classList.add('hidden');
    openQrScanner();
}

function handleQrFile(input) {
    const file = input.files && input.files[0];
    if (!file) return;
    document.getElementById('qr-status').textContent = 'Membaca foto QR...';
    const reader = new Html5Qrcode('qr-reader');
    reader.scanFile(file, true).then(handleQrDecoded, () => {
        document.getElementById('qr-status').textContent = '⚠️ QR tidak terbaca dari foto. Pastikan foto jelas dan coba lagi.';
    });
    input.value = '';
}

async function handleQrDecoded(decodedText) {
    const statusEl = document.getElementById('qr-status');
    clearQrError();

    let url;
    try {
        url = new URL(decodedText);
    } catch (e) {
        qrError('⚠️ Format QR tidak dikenali.');
        startQrCamera();
        return;
    }

    // Hanya izinkan URL dari domain aplikasi ini
    if (url.host !== window.location.host) {
        qrError('⚠️ QR tidak valid untuk aplikasi ini.');
        startQrCamera();
        return;
    }

    // Hanya QR check-in cabang
    if (!/^\/customer\/checkin\/\d+\/?$/.test(url.pathname)) {
        qrError('⚠️ QR ini bukan QR check-in cabang.');
        startQrCamera();
        return;
    }

    statusEl.textContent = '✅ QR terbaca — memeriksa...';

    try {
        // Cek dulu ke server: modal hanya ditutup bila check-in benar-benar sukses.
        const res = await fetch(url.toString(), { credentials: 'same-origin', redirect: 'follow' });
        const finalUrl = new URL(res.url);
        const success = res.ok && /\/customer\/queue\/\d+\/status/.test(finalUrl.pathname);

        if (success) {
            statusEl.textContent = '✅ Check-in berhasil, mengalihkan...';
            window.location.href = finalUrl.toString();
            return;
        }

        qrError('⚠️ QR kedaluwarsa atau tidak cocok. Minta loket menampilkan QR terbaru, lalu scan lagi.');
        startQrCamera();
    } catch (e) {
        qrError('⚠️ Gagal memeriksa QR. Periksa koneksi lalu scan lagi.');
        startQrCamera();
    }
}

function closeQrScanner() {
    const modal = document.getElementById('qr-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    if (html5QrCode) {
        // stop() bisa melempar error sinkron bila kamera belum pernah jalan
        try { html5QrCode.stop().catch(() => {}); } catch (e) { /* belum berjalan */ }
        html5QrCode = null;
    }
}

// Sengaja TIDAK menutup modal saat backdrop tersentuh: pelanggan sering
// menyentuh layar tanpa sengaja saat mengarahkan kamera. Modal hanya tertutup
// lewat tombol X atau otomatis setelah scan BERHASIL (redirect ke status).
</script>
@endpush
