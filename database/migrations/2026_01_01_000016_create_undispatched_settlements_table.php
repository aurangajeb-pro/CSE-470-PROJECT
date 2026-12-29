<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undispatched_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('administrator_id')->constrained('users');
            $table->timestampTz('approved_at');
            $table->text('reason');
            $table->string('evidence_path');
            $table->jsonb('items');
            $table->jsonb('shipment_ids');
            $table->decimal('material_credit_bdt', 14, 2);
            $table->decimal('delivery_credit_bdt', 14, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undispatched_settlements');
    }
};
