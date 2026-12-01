<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('kiosk_devices', 'sync_requested_at')) {
                $table->timestamp('sync_requested_at')->nullable()->after('last_seen_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            if (Schema::hasColumn('kiosk_devices', 'sync_requested_at')) {
                $table->dropColumn('sync_requested_at');
            }
        });
    }
};
