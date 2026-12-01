<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('utility_options', 'rules')) {
            Schema::table('utility_options', function (Blueprint $table) {
                $table->json('rules')->nullable()->after('is_active');
            });
        }

        // Permanently remove the test "Woww" monetization option if present.
        DB::table('utility_options')
            ->where('group_key', 'monetization_bases')
            ->whereRaw('LOWER(TRIM(label)) LIKE ?', ['wow%'])
            ->delete();

        // Migrate existing global monetization_settings into each option's rules JSON.
        $settings = DB::table('utility_options')
            ->where('group_key', 'monetization_settings')
            ->whereNull('deleted_at')
            ->pluck('value', 'label')
            ->all();

        $factor = (string) ($settings['factor'] ?? '0.0481927');

        $regularRules = json_encode([
            'allowed_leave' => 'vl_only',
            'factor' => $factor,
            'min_balance' => (float) ($settings['regular_min_balance'] ?? 15),
            'min_days' => (float) ($settings['regular_min_days'] ?? 10),
            'min_retained' => (float) ($settings['regular_min_retained'] ?? 5),
            'max_annual' => (float) ($settings['regular_max_annual'] ?? 30),
            'min_percent' => 0,
            'requires_attachment' => false,
        ]);

        $exceptionalRules = json_encode([
            'allowed_leave' => 'vl_sl_exhaust_vl',
            'factor' => $factor,
            'min_balance' => 0,
            'min_days' => 1,
            'min_retained' => 0,
            'max_annual' => 0,
            'min_percent' => (float) ($settings['exceptional_min_percent'] ?? 50),
            'requires_attachment' => true,
        ]);

        DB::table('utility_options')
            ->where('group_key', 'monetization_bases')
            ->where('value', 'regular')
            ->whereNull('rules')
            ->update(['rules' => $regularRules]);

        DB::table('utility_options')
            ->where('group_key', 'monetization_bases')
            ->where('value', 'exceptional')
            ->whereNull('rules')
            ->update(['rules' => $exceptionalRules]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('utility_options', 'rules')) {
            Schema::table('utility_options', function (Blueprint $table) {
                $table->dropColumn('rules');
            });
        }
    }
};
