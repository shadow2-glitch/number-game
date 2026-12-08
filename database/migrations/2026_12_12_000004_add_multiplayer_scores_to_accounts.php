<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->unsignedInteger('multiplayer_score')->default(0);
            $table->unsignedInteger('multiplayer_games_played')->default(0);
            $table->unsignedInteger('multiplayer_wins')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn([
                'multiplayer_score',
                'multiplayer_games_played',
                'multiplayer_wins',
            ]);
        });
    }
};
