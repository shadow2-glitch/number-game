<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ComputerGame extends Model
{
    use HasFactory;

    protected $fillable = [
        'account_id',
        'match_id',
        'round_number',
        'target',
        'player_numbers',
        'computer_numbers',
        'computer_value',
        'computer_answer_at',
        'status',
        'human_expression',
        'human_value',
        'points',
        'outcome',
        'settings',
        'opponents',
        'started_at',
        'ends_at',
        'finished_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'target' => 'integer',
        'player_numbers' => 'array',
        'computer_numbers' => 'array',
        'computer_value' => 'integer',
        'computer_answer_at' => 'datetime',
        'human_value' => 'integer',
        'points' => 'integer',
        'settings' => 'array',
        'opponents' => 'array',
        'started_at' => 'datetime',
        'ends_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(ComputerMatch::class, 'match_id');
    }
}
