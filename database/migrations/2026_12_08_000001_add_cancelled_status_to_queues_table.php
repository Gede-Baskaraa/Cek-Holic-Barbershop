<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE queues MODIFY COLUMN status ENUM('pending', 'active', 'called', 'completed', 'skipped', 'expired', 'cancelled') NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('queues', function (Blueprint $table) {
                $table->string('status', 20)->default('pending')->change();
            });
        }

        if (! Schema::hasColumn('queues', 'cancelled_at')) {
            Schema::table('queues', function (Blueprint $table) {
                $table->timestamp('cancelled_at')->nullable()->after('expired_at');
            });
        }
    }

    public function down(): void
    {
        DB::table('queues')
            ->where('status', 'cancelled')
            ->update(['status' => 'expired']);

        if (Schema::hasColumn('queues', 'cancelled_at')) {
            Schema::table('queues', function (Blueprint $table) {
                $table->dropColumn('cancelled_at');
            });
        }

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE queues MODIFY COLUMN status ENUM('pending', 'active', 'called', 'completed', 'skipped', 'expired') NOT NULL DEFAULT 'pending'");
        }
    }
};
