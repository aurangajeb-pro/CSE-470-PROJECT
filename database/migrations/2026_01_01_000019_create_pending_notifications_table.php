<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->string('event_key');
            $table->string('type');
            $table->jsonb('payload');
            $table->unique(['recipient_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_notifications');
    }
};
