<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['leave_requests', 'cto_requests', 'travel_orders', 'locator_slips'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('status', 'expired')->update(['status' => 'pending']);
            }
        }
    }

    public function down(): void
    {
        // Intentionally left blank.
    }
};
