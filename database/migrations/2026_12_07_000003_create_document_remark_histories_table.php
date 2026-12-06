<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_remark_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('document_type', 16); // pds, saln
            $table->unsignedSmallInteger('record_year')->nullable();
            $table->string('section_name')->nullable();
            $table->string('action', 32); // returned, approved, rejected
            $table->text('remarks');
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'document_type', 'record_year'], 'doc_remark_history_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_remark_histories');
    }
};
