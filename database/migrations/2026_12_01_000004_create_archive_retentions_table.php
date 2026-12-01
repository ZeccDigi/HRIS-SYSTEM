<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_retentions', function (Blueprint $table) {
            $table->id();
            $table->string('category', 100);
            $table->unsignedBigInteger('record_id');
            $table->string('retention_policy', 30)->default('standard_10y');
            $table->date('review_date')->nullable();
            $table->string('authorization_reference', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['category', 'record_id']);
            $table->index(['retention_policy', 'review_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_retentions');
    }
};
