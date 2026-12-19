<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('composition');
            $table->text('fabric_type');
            $table->text('color');
            $table->text('condition');
            $table->text('grade');
            $table->text('contamination_notes')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->timestampsTz();

            $table->index(['batch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_inspections');
    }
};
