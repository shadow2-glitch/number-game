<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'username',
        'username_normalized',
        'token_hash',
        'computer_score',
        'computer_games_played',
        'computer_wins',
        'multiplayer_score',
        'multiplayer_games_played',
        'multiplayer_wins',
        'last_seen_at',
    ];

    protected $hidden = [
        'token_hash',
        'username_normalized',
    ];

    protected $casts = [
        'computer_score' => 'integer',
        'computer_games_played' => 'integer',
        'computer_wins' => 'integer',
        'multiplayer_score' => 'integer',
        'multiplayer_games_played' => 'integer',
        'multiplayer_wins' => 'integer',
        'last_seen_at' => 'datetime',
    ];

    public function computerGames(): HasMany
    {
        return $this->hasMany(ComputerGame::class);
    }

    public function roomPlayers(): HasMany
    {
        return $this->hasMany(RoomPlayer::class);
    }
}
