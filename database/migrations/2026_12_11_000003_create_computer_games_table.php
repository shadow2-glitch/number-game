<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('computer_games', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('target');
            $table->json('player_numbers');
            $table->json('computer_numbers');
            $table->integer('computer_value');
            $table->timestamp('computer_answer_at');
            $table->string('status', 20)->default('playing');
            $table->string('human_expression')->nullable();
            $table->integer('human_value')->nullable();
            $table->unsignedInteger('points')->default(0);
            $table->string('outcome')->nullable();
            $table->json('settings');
            $table->timestamp('started_at');
            $table->timestamp('ends_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'status'], 'computer_games_account_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('computer_games');
    }
};
