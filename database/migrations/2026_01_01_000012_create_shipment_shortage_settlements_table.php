<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_shortage_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at');
            $table->text('reason');
            $table->text('evidence_path');
            $table->jsonb('items');
            $table->decimal('material_credit_bdt', 14, 2);
            $table->decimal('delivery_credit_bdt', 14, 2);
        });

        DB::statement('ALTER TABLE shipment_shortage_settlements ADD CONSTRAINT shortage_credits_nonnegative CHECK (material_credit_bdt >= 0 AND delivery_credit_bdt >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_shortage_settlements');
    }
};
