<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RoomPlayer extends Model
{
    use HasFactory;

    protected $fillable = [
        'room_id',
        'account_id',
        'token',
        'name',
        'private_numbers',
        'submission',
        'last_seen_at',
        'left_at',
        'score',
        'mic_enabled',
        'avatar',
        'ready_for_next',
    ];

    protected $casts = [
        'private_numbers' => 'array',
        'submission' => 'array',
        'last_seen_at' => 'datetime',
        'left_at' => 'datetime',
        'score' => 'integer',
        'mic_enabled' => 'boolean',
        'ready_for_next' => 'boolean',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
