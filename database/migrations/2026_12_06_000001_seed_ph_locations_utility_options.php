<?php

use App\Support\UtilityOptionRegistry;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UtilityOptionRegistry::ensurePhLocations();
    }

    public function down(): void
    {
        // Keep seeded PSGC utility options intact on rollback.
    }
};
