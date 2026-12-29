<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained('order_items')->restrictOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->decimal('quantity_kg', 14, 3);
            $table->decimal('remaining_kg', 14, 3);
            $table->string('status', 32)->default('reserved');
            $table->timestampsTz();

            $table->index(['listing_id', 'status']);
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_qty_bounds CHECK (quantity_kg > 0 AND remaining_kg >= 0 AND remaining_kg <= quantity_kg)');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('reserved', 'consumed', 'released'))");

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->restrictOnDelete();
            $table->foreignId('shipment_item_id')->nullable()->constrained('shipment_items')->restrictOnDelete();
            $table->foreignId('return_request_id')->nullable()->constrained('return_requests')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('type', 32);
            $table->decimal('quantity_kg', 14, 3);
            $table->text('operation_key')->unique();
            $table->text('reason')->nullable();
            $table->timestampsTz();

            $table->index(['batch_id', 'created_at']);
            $table->index('listing_id');
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('allocate', 'deallocate', 'reserve', 'release', 'dispatch', 'return', 'adjust_in', 'adjust_out'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_pos CHECK (quantity_kg > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('reservations');
    }
};
