<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('username', 20);
            $table->string('username_normalized', 20)->unique();
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('computer_score')->default(0);
            $table->unsignedInteger('computer_games_played')->default(0);
            $table->unsignedInteger('computer_wins')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['computer_score', 'computer_wins'], 'accounts_leaderboard_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
