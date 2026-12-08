<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_players', function (Blueprint $table): void {
            $table->foreignId('account_id')->nullable()->after('room_id')->constrained()->nullOnDelete();
            $table->boolean('mic_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('room_players', function (Blueprint $table): void {
            $table->dropForeign(['account_id']);
            $table->dropColumn(['account_id', 'mic_enabled']);
        });
    }
};
