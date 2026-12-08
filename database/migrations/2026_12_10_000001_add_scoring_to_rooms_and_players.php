<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->unsignedInteger('round_number')->default(0);
            $table->string('round_kind', 20)->default('regular');
            $table->unsignedInteger('tiebreak_attempt')->default(0);
            $table->json('tiebreak_player_ids')->nullable();
            $table->unsignedBigInteger('winner_player_id')->nullable();
            $table->string('winner_name')->nullable();
            $table->string('winner_reason')->nullable();
        });

        Schema::table('room_players', function (Blueprint $table): void {
            $table->integer('score')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('room_players', function (Blueprint $table): void {
            $table->dropColumn('score');
        });

        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn([
                'round_number',
                'round_kind',
                'tiebreak_attempt',
                'tiebreak_player_ids',
                'winner_player_id',
                'winner_name',
                'winner_reason',
            ]);
        });
    }
};
