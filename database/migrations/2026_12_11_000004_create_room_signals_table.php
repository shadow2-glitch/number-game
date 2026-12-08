<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_signals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('from_player_id');
            $table->unsignedBigInteger('to_player_id');
            $table->string('type', 20);
            $table->json('payload');
            $table->timestamps();

            $table->index(['room_id', 'to_player_id', 'id'], 'room_signals_inbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_signals');
    }
};
