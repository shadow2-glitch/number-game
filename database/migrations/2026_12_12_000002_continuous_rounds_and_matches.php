<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->boolean('autoplay_next')->default(false);
        });

        Schema::create('computer_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->json('settings');
            $table->json('opponents');
            $table->json('opponent_scores');
            $table->unsignedInteger('human_score')->default(0);
            $table->string('status', 20)->default('playing');
            $table->unsignedInteger('round_number')->default(1);
            $table->unsignedBigInteger('current_game_id')->nullable()->index();
            $table->timestamp('next_round_at')->nullable();
            $table->string('winner_name')->nullable();
            $table->string('winner_type')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'status'], 'computer_matches_account_status_idx');
        });

        Schema::table('computer_games', function (Blueprint $table): void {
            $table->foreignId('match_id')->nullable()->after('account_id')->constrained('computer_matches')->nullOnDelete();
            $table->unsignedInteger('round_number')->default(1)->after('match_id');
        });
    }

    public function down(): void
    {
        Schema::table('computer_games', function (Blueprint $table): void {
            $table->dropForeign(['match_id']);
            $table->dropColumn(['match_id', 'round_number']);
        });

        Schema::dropIfExists('computer_matches');

        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn('autoplay_next');
        });
    }
};
