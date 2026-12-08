<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_players', function (Blueprint $table): void {
            $table->string('avatar', 20)->default('blue');
        });

        Schema::table('computer_games', function (Blueprint $table): void {
            $table->json('opponents')->nullable();
        });

        Schema::create('game_research_records', function (Blueprint $table): void {
            $table->id();
            $table->string('game_type', 20);
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('computer_game_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('round_number')->default(1);
            $table->string('round_kind', 20)->default('regular');
            $table->unsignedInteger('target');
            $table->json('settings')->nullable();
            $table->string('player_name', 100);
            $table->string('player_type', 20);
            $table->string('avatar', 20)->nullable();
            $table->text('strategy_expression')->nullable();
            $table->integer('submitted_value')->nullable();
            $table->unsignedInteger('distance')->nullable();
            $table->boolean('exact')->default(false);
            $table->boolean('best')->default(false);
            $table->unsignedInteger('points')->default(0);
            $table->string('outcome')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['game_type', 'created_at'], 'research_game_created_idx');
            $table->index(['room_id', 'round_number', 'id'], 'research_room_round_idx');
            $table->index('computer_game_id', 'research_computer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_research_records');

        Schema::table('computer_games', function (Blueprint $table): void {
            $table->dropColumn('opponents');
        });

        Schema::table('room_players', function (Blueprint $table): void {
            $table->dropColumn('avatar');
        });
    }
};
