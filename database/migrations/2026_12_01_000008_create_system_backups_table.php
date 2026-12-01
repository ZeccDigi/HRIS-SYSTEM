<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_backups')) {
            return;
        }

        Schema::create('system_backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename')->unique();
            $table->string('disk', 50)->default('backups');
            $table->string('type', 20)->default('full'); // database | full
            $table->string('trigger', 20)->default('manual'); // manual | scheduled
            $table->string('status', 20)->default('completed'); // completed | failed
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->unsignedInteger('tables_count')->nullable();
            $table->unsignedInteger('files_count')->default(0);
            $table->text('notes')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_backups');
    }
};
