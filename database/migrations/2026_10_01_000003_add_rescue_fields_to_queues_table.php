<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Antrean yang dilewati tidak langsung hangus: customer diberi jendela
 * penyelamatan (maks. 60 menit, dibatasi jam tutup cabang dikurangi durasi
 * layanan). Butuh kolom waktu skip, tenggat penyelamatan, jejak rescue, dan
 * penanda prioritas agar antrean hasil penyelamatan dipanggil lebih dulu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->timestamp('skipped_at')->nullable()->after('completed_at');
            $table->timestamp('rescue_deadline')->nullable()->after('skipped_at');
            $table->timestamp('rescued_at')->nullable()->after('rescue_deadline');
            $table->unsignedTinyInteger('priority')->default(0)->after('status');

            $table->index(['status', 'rescue_deadline'], 'queues_status_rescue_deadline_index');
        });

        // Antrean skipped lama: anggap jendela penyelamatan mulai dari update
        // terakhir. Yang sudah lewat 60 menit akan hangus pada tick berikutnya.
        $deadlineExpr = DB::getDriverName() === 'sqlite'
            ? "datetime(updated_at, '+60 minutes')"
            : 'DATE_ADD(updated_at, INTERVAL 60 MINUTE)';

        DB::table('queues')
            ->where('status', 'skipped')
            ->whereNull('rescue_deadline')
            ->update([
                'skipped_at'      => DB::raw('updated_at'),
                'rescue_deadline' => DB::raw($deadlineExpr),
            ]);
    }

    public function down(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->dropIndex('queues_status_rescue_deadline_index');
            $table->dropColumn(['skipped_at', 'rescue_deadline', 'rescued_at', 'priority']);
        });
    }
};
