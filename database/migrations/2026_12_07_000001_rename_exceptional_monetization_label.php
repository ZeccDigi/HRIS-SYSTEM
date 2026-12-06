<?php

use App\Models\UtilityOption;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UtilityOption::withTrashed()
            ->where('group_key', 'monetization_bases')
            ->where('value', 'exceptional')
            ->where('label', 'Exceptional VL / SL monetization')
            ->update(['label' => 'Special VL / SL monetization']);

        UtilityOption::withTrashed()
            ->where('group_key', 'monetization_settings')
            ->where('label', 'exceptional_label')
            ->where('value', 'Exceptional VL / SL monetization')
            ->update(['value' => 'Special VL / SL monetization']);
    }

    public function down(): void
    {
        UtilityOption::withTrashed()
            ->where('group_key', 'monetization_bases')
            ->where('value', 'exceptional')
            ->where('label', 'Special VL / SL monetization')
            ->update(['label' => 'Exceptional VL / SL monetization']);

        UtilityOption::withTrashed()
            ->where('group_key', 'monetization_settings')
            ->where('label', 'exceptional_label')
            ->where('value', 'Special VL / SL monetization')
            ->update(['value' => 'Exceptional VL / SL monetization']);
    }
};
