<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->text('material_type');
            $table->text('composition');
            $table->text('color');
            $table->text('condition');
            $table->decimal('cost_per_kg_bdt', 14, 2);
            $table->decimal('on_hand_kg', 14, 3)->default('0.000');
            $table->string('status', 32)->default('active');
            $table->timestampsTz();

            $table->index(['supplier_id', 'status']);
        });

        DB::statement('ALTER TABLE batches ADD CONSTRAINT batches_cost_nonneg CHECK (cost_per_kg_bdt >= 0)');
        DB::statement('ALTER TABLE batches ADD CONSTRAINT batches_on_hand_nonneg CHECK (on_hand_kg >= 0)');
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batches_status_check CHECK (status IN ('active', 'archived'))");

        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->string('channel', 32);
            $table->string('sale_unit', 32);
            $table->decimal('kg_per_bundle', 14, 3)->nullable();
            $table->decimal('unit_price_bdt', 14, 2);
            $table->decimal('min_order_quantity', 14, 3);
            $table->decimal('allocated_kg', 14, 3)->default('0.000');
            $table->decimal('reserved_kg', 14, 3)->default('0.000');
            $table->string('status', 32)->default('active');
            $table->timestampsTz();

            $table->index(['supplier_id', 'status']);
            $table->index('batch_id');
        });

        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_channel_check CHECK (channel IN ('b2b', 'b2c'))");
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_sale_unit_check CHECK (sale_unit IN ('kg', 'bundle'))");
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_b2b_kg_only_check CHECK (channel <> 'b2b' OR sale_unit = 'kg')");
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_bundle_kg_check CHECK ((sale_unit = 'bundle' AND kg_per_bundle IS NOT NULL AND kg_per_bundle > 0) OR (sale_unit = 'kg' AND kg_per_bundle IS NULL))");
        DB::statement('ALTER TABLE listings ADD CONSTRAINT listings_price_pos CHECK (unit_price_bdt > 0)');
        DB::statement('ALTER TABLE listings ADD CONSTRAINT listings_min_qty_pos CHECK (min_order_quantity > 0)');
        DB::statement('ALTER TABLE listings ADD CONSTRAINT listings_stock_bounds_check CHECK (reserved_kg >= 0 AND allocated_kg >= 0 AND reserved_kg <= allocated_kg)');
        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_status_check CHECK (status IN ('active', 'archived'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
        Schema::dropIfExists('batches');
    }
};
