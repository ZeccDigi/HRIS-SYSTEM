<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retirement_records', function (Blueprint $table) {
            if (! Schema::hasColumn('retirement_records', 'account_archive_at')) {
                $table->timestamp('account_archive_at')->nullable()->after('recorded_by');
            }
            if (! Schema::hasColumn('retirement_records', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('account_archive_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('retirement_records', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('retirement_records', 'account_archive_at') ? 'account_archive_at' : null,
                Schema::hasColumn('retirement_records', 'archived_at') ? 'archived_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
