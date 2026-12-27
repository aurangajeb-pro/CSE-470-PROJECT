<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('business_name');
            $table->text('private_document_path');
            $table->string('status', 32)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE business_verifications ADD CONSTRAINT business_verifications_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
        DB::statement("CREATE UNIQUE INDEX business_verifications_one_active_per_user ON business_verifications (user_id) WHERE status IN ('pending', 'approved')");
    }

    public function down(): void
    {
        Schema::dropIfExists('business_verifications');
    }
};
