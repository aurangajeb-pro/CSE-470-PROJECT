<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->restrictOnDelete();
            $table->foreignId('rfq_id')->nullable()->unique()->constrained('rfqs')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['buyer_id', 'supplier_id']);
        });

        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_no_self_check CHECK (buyer_id <> supplier_id)');
        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_context_check CHECK (listing_id IS NOT NULL OR rfq_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
