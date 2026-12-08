<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_players', function (Blueprint $table): void {
            $table->index(['room_id', 'left_at', 'id'], 'room_players_room_active_idx');
        });

        Schema::table('game_rounds', function (Blueprint $table): void {
            $table->index(['room_id', 'id'], 'game_rounds_room_latest_idx');
        });
    }

    public function down(): void
    {
        Schema::table('game_rounds', function (Blueprint $table): void {
            $table->dropIndex('game_rounds_room_latest_idx');
        });

        Schema::table('room_players', function (Blueprint $table): void {
            $table->dropIndex('room_players_room_active_idx');
        });
    }
};
