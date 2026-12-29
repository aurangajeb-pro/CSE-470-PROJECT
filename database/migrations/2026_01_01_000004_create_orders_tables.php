<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->string('channel', 32);
            $table->foreignId('quotation_id')->nullable()->unique()->constrained('quotations')->restrictOnDelete();
            $table->uuid('checkout_key')->nullable();
            $table->unique(['buyer_id', 'checkout_key']);
            $table->string('status', 32)->default('confirmed');
            $table->integer('agreed_shipment_count');
            $table->decimal('subtotal_bdt', 14, 2);
            $table->decimal('delivery_charge_bdt', 14, 2)->default('0.00');
            $table->decimal('total_bdt', 14, 2);
            $table->string('payment_terms', 32);
            $table->decimal('advance_amount_bdt', 14, 2)->default('0.00');
            $table->timestampTz('advance_due_at')->nullable();
            $table->text('delivery_address');
            $table->jsonb('buyer_snapshot');
            $table->jsonb('supplier_snapshot');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['buyer_id', 'status']);
            $table->index(['supplier_id', 'status']);
            $table->index(['status', 'advance_due_at']);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_no_self_check CHECK (buyer_id <> supplier_id)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_channel_check CHECK (channel IN ('b2b', 'b2c'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('confirmed', 'processing', 'shipped', 'delivered', 'completed', 'cancelled', 'returned'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_shipments_pos CHECK (agreed_shipment_count > 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal_bdt >= 0 AND delivery_charge_bdt >= 0 AND total_bdt = subtotal_bdt + delivery_charge_bdt AND advance_amount_bdt >= 0 AND advance_amount_bdt <= total_bdt)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_terms_check CHECK (payment_terms IN ('full_advance', 'partial_advance', 'on_delivery'))");

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->jsonb('material_snapshot');
            $table->string('sale_unit', 32);
            $table->decimal('quantity', 14, 3);
            $table->decimal('kg_per_bundle', 14, 3)->nullable();
            $table->decimal('quantity_kg', 14, 3);
            $table->decimal('unit_price_bdt', 14, 2);
            $table->decimal('unit_cost_bdt', 14, 2);
            $table->decimal('line_total_bdt', 14, 2);
            $table->timestampsTz();

            $table->index('order_id');
            $table->index('listing_id');
            $table->index('batch_id');
        });

        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_sale_unit_check CHECK (sale_unit IN ('kg', 'bundle'))");
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_positive_check CHECK (quantity > 0 AND quantity_kg > 0 AND unit_price_bdt > 0 AND unit_cost_bdt >= 0 AND line_total_bdt > 0)');

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('previous_status', 32)->nullable();
            $table->string('new_status', 32);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'created_at']);
        });

        DB::statement("ALTER TABLE order_status_histories ADD CONSTRAINT order_status_histories_prev_check CHECK (previous_status IS NULL OR previous_status IN ('confirmed', 'processing', 'shipped', 'delivered', 'completed', 'cancelled', 'returned'))");
        DB::statement("ALTER TABLE order_status_histories ADD CONSTRAINT order_status_histories_new_check CHECK (new_status IN ('confirmed', 'processing', 'shipped', 'delivered', 'completed', 'cancelled', 'returned'))");

        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('status', 32)->default('requested');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'status']);
        });

        DB::statement("ALTER TABLE return_requests ADD CONSTRAINT return_requests_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'received'))");
        DB::statement("CREATE UNIQUE INDEX return_requests_one_active_per_order ON return_requests (order_id) WHERE status IN ('requested', 'approved', 'received')");
    }

    public function down(): void
    {
        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
