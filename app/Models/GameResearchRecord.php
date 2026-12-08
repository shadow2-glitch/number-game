<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GameResearchRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_type',
        'room_id',
        'computer_game_id',
        'round_number',
        'round_kind',
        'target',
        'settings',
        'player_name',
        'player_type',
        'avatar',
        'strategy_expression',
        'submitted_value',
        'distance',
        'exact',
        'best',
        'points',
        'outcome',
        'submitted_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'target' => 'integer',
        'settings' => 'array',
        'submitted_value' => 'integer',
        'distance' => 'integer',
        'exact' => 'boolean',
        'best' => 'boolean',
        'points' => 'integer',
        'submitted_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function computerGame(): BelongsTo
    {
        return $this->belongsTo(ComputerGame::class);
    }
}
