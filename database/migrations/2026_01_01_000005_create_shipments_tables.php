<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->integer('sequence_no');
            $table->text('transporter_name')->nullable();
            $table->text('transporter_contact')->nullable();
            $table->text('vehicle_reference')->nullable();
            $table->text('tracking_reference')->nullable();
            $table->decimal('delivery_charge_bdt', 14, 2)->default('0.00');
            $table->string('status', 32)->default('pending');
            $table->timestampTz('estimated_delivery_at')->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->text('proof_of_delivery')->nullable();
            $table->timestampsTz();

            $table->unique(['order_id', 'sequence_no']);
            $table->index(['order_id', 'status']);
        });

        DB::statement('ALTER TABLE shipments ADD CONSTRAINT shipments_seq_pos CHECK (sequence_no >= 1)');
        DB::statement('ALTER TABLE shipments ADD CONSTRAINT shipments_charge_nonneg CHECK (delivery_charge_bdt >= 0)');
        DB::statement("ALTER TABLE shipments ADD CONSTRAINT shipments_status_check CHECK (status IN ('pending', 'dispatched', 'in_transit', 'delivered', 'cancelled'))");

        Schema::create('shipment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->decimal('allocated_quantity', 14, 3)->default('0.000');
            $table->decimal('dispatched_quantity', 14, 3)->default('0.000');
            $table->decimal('received_quantity', 14, 3)->default('0.000');
            $table->timestampsTz();

            $table->unique(['shipment_id', 'order_item_id']);
        });

        DB::statement('ALTER TABLE shipment_items ADD CONSTRAINT shipment_items_qty_bounds CHECK (received_quantity >= 0 AND received_quantity <= dispatched_quantity AND dispatched_quantity <= allocated_quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_items');
        Schema::dropIfExists('shipments');
    }
};
