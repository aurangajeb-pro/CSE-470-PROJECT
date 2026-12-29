<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->text('invoice_number')->unique();
            $table->timestampTz('issued_at');
            $table->decimal('total_bdt', 14, 2);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_total_nonneg CHECK (total_bdt >= 0)');

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->text('receipt_number')->unique();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->unique()->constrained('refunds')->restrictOnDelete();
            $table->string('receipt_type', 32);
            $table->decimal('amount_bdt', 14, 2);
            $table->timestampTz('issued_at');
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_type_check CHECK (receipt_type IN ('payment', 'refund'))");
        DB::statement('ALTER TABLE receipts ADD CONSTRAINT receipts_amount_pos CHECK (amount_bdt > 0)');
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_exclusive_source CHECK ((payment_id IS NOT NULL AND refund_id IS NULL AND receipt_type = 'payment') OR (payment_id IS NULL AND refund_id IS NOT NULL AND receipt_type = 'refund'))");

        Schema::create('supervised_payment_evidence', function (Blueprint $table) {
            $table->foreignId('payment_id')->primary()->constrained();
            $table->foreignId('administrator_id')->constrained('users');
            $table->timestampTz('recorded_at');
            $table->text('reason');
            $table->string('evidence_path');
        });

        DB::statement(
            "INSERT INTO invoices (order_id, invoice_number, issued_at, total_bdt, created_at, updated_at)
             SELECT id, 'INV-' || to_char(created_at AT TIME ZONE 'UTC', 'YYYY') || '-' ||
                    lpad(id::text, greatest(6, length(id::text)), '0'), created_at, total_bdt, now(), now()
             FROM orders
             ON CONFLICT (order_id) DO NOTHING"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('supervised_payment_evidence');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('invoices');
    }
};
