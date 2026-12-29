<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->unique()->constrained('orders')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE conversations DROP CONSTRAINT conversations_context_check');
        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_context_check CHECK (listing_id IS NOT NULL OR rfq_id IS NOT NULL OR order_id IS NOT NULL)');
        DB::statement(
            'UPDATE conversations SET order_id = matched.order_id FROM (
                SELECT DISTINCT ON (quotations.rfq_id) quotations.rfq_id, orders.id AS order_id
                FROM orders JOIN quotations ON quotations.id = orders.quotation_id
                ORDER BY quotations.rfq_id, orders.id
            ) AS matched WHERE conversations.rfq_id = matched.rfq_id'
        );

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampsTz();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('notifiable_type');
            $table->foreignId('notifiable_id')->constrained('users')->restrictOnDelete();
            $table->text('type');
            $table->jsonb('data');
            $table->text('event_key');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->unique(['notifiable_type', 'notifiable_id', 'event_key']);
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('messages');
        DB::statement('ALTER TABLE conversations DROP CONSTRAINT conversations_context_check');
        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_context_check CHECK (listing_id IS NOT NULL OR rfq_id IS NOT NULL)');
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
