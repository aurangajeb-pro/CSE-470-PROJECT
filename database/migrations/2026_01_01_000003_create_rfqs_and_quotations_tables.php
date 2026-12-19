<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->decimal('requested_quantity', 14, 3);
            $table->decimal('proposed_unit_price_bdt', 14, 2);
            $table->timestampTz('expires_at');
            $table->string('status', 32)->default('open');
            $table->text('delivery_address');
            $table->text('note')->nullable();
            $table->timestampsTz();

            $table->index(['buyer_id', 'status', 'expires_at']);
            $table->index(['supplier_id', 'status']);
            $table->index('listing_id');
        });

        DB::statement('ALTER TABLE rfqs ADD CONSTRAINT rfqs_no_self_check CHECK (buyer_id <> supplier_id)');
        DB::statement('ALTER TABLE rfqs ADD CONSTRAINT rfqs_qty_pos CHECK (requested_quantity > 0)');
        DB::statement('ALTER TABLE rfqs ADD CONSTRAINT rfqs_price_pos CHECK (proposed_unit_price_bdt > 0)');
        DB::statement("ALTER TABLE rfqs ADD CONSTRAINT rfqs_status_check CHECK (status IN ('open', 'converted', 'cancelled', 'expired'))");

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->restrictOnDelete();
            $table->foreignId('offered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->integer('revision');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price_bdt', 14, 2);
            $table->decimal('delivery_charge_bdt', 14, 2)->default('0.00');
            $table->text('delivery_terms');
            $table->integer('planned_shipment_count');
            $table->string('payment_terms', 32);
            $table->decimal('advance_amount_bdt', 14, 2)->default('0.00');
            $table->timestampTz('expires_at');
            $table->string('status', 32)->default('pending');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();

            $table->unique(['rfq_id', 'revision']);
            $table->index(['rfq_id', 'status']);
        });

        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_revision_pos CHECK (revision > 0)');
        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_qty_pos CHECK (quantity > 0)');
        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_price_pos CHECK (unit_price_bdt > 0)');
        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_delivery_nonneg CHECK (delivery_charge_bdt >= 0)');
        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_shipments_pos CHECK (planned_shipment_count > 0)');
        DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_payment_terms_check CHECK (payment_terms IN ('full_advance', 'partial_advance', 'on_delivery'))");
        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_advance_nonneg CHECK (advance_amount_bdt >= 0)');
        DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_status_check CHECK (status IN ('pending', 'accepted', 'rejected', 'superseded', 'cancelled', 'expired', 'converted'))");
        DB::statement("CREATE UNIQUE INDEX quotations_one_active_per_rfq ON quotations (rfq_id) WHERE status IN ('pending', 'accepted')");
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('rfqs');
    }
};
