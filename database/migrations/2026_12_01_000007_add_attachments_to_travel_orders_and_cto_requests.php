<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('travel_orders', 'attachments')) {
            Schema::table('travel_orders', function (Blueprint $table) {
                $table->json('attachments')->nullable()->after('attachment_path');
            });
        }

        if (! Schema::hasColumn('cto_requests', 'attachments')) {
            Schema::table('cto_requests', function (Blueprint $table) {
                $table->json('attachments')->nullable()->after('attachment_original_name');
            });
        }

        // Backfill existing Travel Authority single attachments
        DB::table('travel_orders')
            ->whereNotNull('attachment_path')
            ->whereNull('attachments')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('travel_orders')
                        ->where('id', $row->id)
                        ->update([
                            'attachments' => json_encode([[
                                'path' => $row->attachment_path,
                                'name' => basename((string) $row->attachment_path) ?: 'Supporting document.pdf',
                            ]]),
                        ]);
                }
            });

        // Backfill existing CTO single attachments
        DB::table('cto_requests')
            ->whereNotNull('attachment_path')
            ->whereNull('attachments')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('cto_requests')
                        ->where('id', $row->id)
                        ->update([
                            'attachments' => json_encode([[
                                'path' => $row->attachment_path,
                                'name' => $row->attachment_original_name ?: 'Supporting document.pdf',
                            ]]),
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('travel_orders', 'attachments')) {
            Schema::table('travel_orders', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }

        if (Schema::hasColumn('cto_requests', 'attachments')) {
            Schema::table('cto_requests', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }
    }
};
