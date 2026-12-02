<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leave_requests', 'is_half_day')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->boolean('is_half_day')->default(false)->after('end_date');
            });
        }

        if (! Schema::hasColumn('leave_requests', 'half_day_period')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->string('half_day_period', 10)->nullable()->after('is_half_day');
            });
        }
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'half_day_period')) {
                $table->dropColumn('half_day_period');
            }
            if (Schema::hasColumn('leave_requests', 'is_half_day')) {
                $table->dropColumn('is_half_day');
            }
        });
    }
};
