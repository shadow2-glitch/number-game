<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Room extends Model
{
    use HasFactory;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_PLAYING = 'playing';

    public const STATUS_FINISHED = 'finished';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'code',
        'host_token',
        'status',
        'settings',
        'target',
        'started_at',
        'ends_at',
        'expires_at',
        'round_number',
        'round_kind',
        'tiebreak_attempt',
        'tiebreak_player_ids',
        'winner_player_id',
        'winner_name',
        'winner_reason',
        'autoplay_next',
    ];

    protected $casts = [
        'settings' => 'array',
        'target' => 'integer',
        'started_at' => 'datetime',
        'ends_at' => 'datetime',
        'expires_at' => 'datetime',
        'round_number' => 'integer',
        'tiebreak_attempt' => 'integer',
        'tiebreak_player_ids' => 'array',
        'winner_player_id' => 'integer',
        'autoplay_next' => 'boolean',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(RoomPlayer::class);
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(GameRound::class);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(RoomSignal::class);
    }
}
