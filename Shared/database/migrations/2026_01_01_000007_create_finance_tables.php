<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount_bdt', 14, 2);
            $table->text('payment_method');
            $table->text('reference');
            $table->string('status', 32)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'status']);
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_pos CHECK (amount_bdt > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('return_request_id')->nullable()->constrained('return_requests')->restrictOnDelete();
            $table->decimal('amount_bdt', 14, 2);
            $table->string('status', 32)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->text('operation_key')->unique();
            $table->timestampsTz();

            $table->index(['order_id', 'status']);
            $table->index('payment_id');
        });

        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_pos CHECK (amount_bdt > 0)');
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('pending', 'completed', 'rejected'))");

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

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('type', 32);
            $table->decimal('amount_bdt', 14, 2);
            $table->text('source_type');
            $table->bigInteger('source_id');
            $table->text('operation_key')->unique();
            $table->timestampsTz();

            $table->index(['order_id', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });

        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_type_check CHECK (type IN ('charge', 'payment', 'credit', 'refund'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_pos CHECK (amount_bdt > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
    }
};
