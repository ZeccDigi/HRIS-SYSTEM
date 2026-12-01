<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leave_requests', 'attachments')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->json('attachments')->nullable()->after('attachment_original_name');
            });
        }

        // Backfill existing single attachment_path into the attachments JSON array.
        DB::table('leave_requests')
            ->whereNotNull('attachment_path')
            ->whereNull('attachments')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('leave_requests')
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
        if (Schema::hasColumn('leave_requests', 'attachments')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }
    }
};
