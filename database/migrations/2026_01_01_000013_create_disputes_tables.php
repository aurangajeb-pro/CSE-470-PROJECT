<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('opened_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('category');
            $table->text('description');
            $table->text('supporting_details')->nullable();
            $table->string('status', 32)->default('open');
            $table->text('resolution')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'status']);
        });

        DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_status_check CHECK (status IN ('open', 'under_review', 'resolved', 'rejected'))");

        Schema::create('dispute_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('disputes')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 32);
            $table->text('notes');
            $table->timestampsTz();

            $table->index(['dispute_id', 'created_at']);
        });

        DB::statement("ALTER TABLE dispute_updates ADD CONSTRAINT dispute_updates_status_check CHECK (status IN ('open', 'under_review', 'resolved', 'rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('dispute_updates');
        Schema::dropIfExists('disputes');
    }
};
