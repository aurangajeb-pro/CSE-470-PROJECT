<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->integer('supplier_rating');
            $table->integer('material_rating');
            $table->text('body');
            $table->string('moderation_status', 32)->default('visible');
            $table->text('moderation_reason')->nullable();
            $table->foreignId('moderated_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->timestampsTz();

            $table->unique(['order_item_id', 'buyer_id']);
            $table->index(['supplier_id', 'moderation_status']);
        });

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_supplier_rating_check CHECK (supplier_rating BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_material_rating_check CHECK (material_rating BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE reviews ADD CONSTRAINT reviews_moderation_status_check CHECK (moderation_status IN ('visible', 'hidden'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
