<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ComputerMatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'account_id',
        'settings',
        'opponents',
        'opponent_scores',
        'human_score',
        'status',
        'round_number',
        'current_game_id',
        'next_round_at',
        'winner_name',
        'winner_type',
        'finished_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'opponents' => 'array',
        'opponent_scores' => 'array',
        'human_score' => 'integer',
        'round_number' => 'integer',
        'next_round_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(ComputerGame::class, 'match_id');
    }

    public function currentGame(): BelongsTo
    {
        return $this->belongsTo(ComputerGame::class, 'current_game_id');
    }
}
