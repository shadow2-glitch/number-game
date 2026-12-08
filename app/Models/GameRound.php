<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GameRound extends Model
{
    use HasFactory;

    protected $fillable = [
        'room_id',
        'round_number',
        'kind',
        'target',
        'status',
        'payload',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'target' => 'integer',
        'payload' => 'array',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
