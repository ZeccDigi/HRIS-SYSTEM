<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('travel_orders', 'tar_attachment_paths')) {
                $table->json('tar_attachment_paths')->nullable()->after('tar_attachment_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('travel_orders', function (Blueprint $table) {
            if (Schema::hasColumn('travel_orders', 'tar_attachment_paths')) {
                $table->dropColumn('tar_attachment_paths');
            }
        });
    }
};
