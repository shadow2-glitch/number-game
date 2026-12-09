<?php

namespace App\Multiplayer;

use App\Games\GameEngine;
use App\Games\GameSettings;
use App\Models\Account;
use App\Models\GameResearchRecord;
use App\Models\GameRound;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Models\RoomSignal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\RandomException;
use RuntimeException;
use Throwable;

final class RoomService
{
    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const MAX_PLAYERS = 5;

    private const DISCONNECT_SECONDS = 30;

    private const HOST_GRACE_SECONDS = 120;

    private const ROOM_LIFETIME_HOURS = 2;

    private const FINISH_LIFETIME_MINUTES = 30;

    private const MAX_TIEBREAKS = 3;

    public function __construct(
        private readonly GameEngine $engine,
        private readonly ScoringService $scoring = new ScoringService,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws RandomException
     */
    public function createRoom(string $hostName, GameSettings $settings, ?Account $account = null, string $avatar = 'blue'): array
    {
        $name = $account?->username ?? $this->validateName($hostName);
        $avatar = $this->validateAvatar($avatar);
        $token = $this->newToken();
        $hash = $this->hashToken($token);

        $room = DB::transaction(function () use ($account, $avatar, $settings, $hash, $name): Room {
            $room = Room::create([
                'code' => $this->newCode(),
                'host_token' => $hash,
                'status' => Room::STATUS_WAITING,
                'settings' => $settings->toArray(),
                'expires_at' => now()->addHours(self::ROOM_LIFETIME_HOURS),
            ]);

            $room->players()->create([
                'account_id' => $account?->id,
                'token' => $hash,
                'name' => $name,
                'avatar' => $avatar,
                'last_seen_at' => now(),
            ]);

            return $room;
        });

        return ['room' => $room, 'token' => $token, 'name' => $name];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RandomException
     */
    public function joinRoom(string $code, string $name, string $token = '', ?Account $account = null, string $avatar = 'blue'): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertStatus($room, [Room::STATUS_WAITING]);

        $name = $account?->username ?? $this->validateName($name);
        $avatar = $this->validateAvatar($avatar);
        $hash = $token !== '' ? $this->hashToken($token) : '';

        if ($hash !== '') {
            $existing = $room->players()->where('token', $hash)->first();

            if ($existing !== null) {
                $existing->update([
                    'account_id' => $account?->id ?? $existing->account_id,
                    'name' => $name,
                    'avatar' => $avatar,
                    'last_seen_at' => now(),
                    'left_at' => null,
                ]);

                return [
                    'room' => $room,
                    'player' => $existing,
                    'token' => $token,
                    'isHost' => hash_equals($room->host_token, $hash),
                ];
            }
        }

        $normalizedName = mb_strtolower($name);
        $duplicate = $room->players()
            ->whereNull('left_at')
            ->where(function ($query) use ($account, $normalizedName): void {
                if ($account !== null) {
                    $query->orWhere('account_id', $account->id);
                }
                $query->orWhereRaw('LOWER(name) = ?', [$normalizedName]);
            })
            ->exists();

        if ($duplicate) {
            throw RoomException::conflict('duplicate_player', 'That player name is already in this room.');
        }

        $activeCount = $room->players()->whereNull('left_at')->count();
        if ($activeCount >= self::MAX_PLAYERS) {
            throw RoomException::full();
        }

        $token = $this->newToken();
        $player = $room->players()->create([
            'account_id' => $account?->id,
            'token' => $this->hashToken($token),
            'name' => $name,
            'avatar' => $avatar,
            'last_seen_at' => now(),
        ]);

        return ['room' => $room, 'player' => $player, 'token' => $token, 'isHost' => false];
    }

    /**
     * @return array<string, mixed>
     */
    public function state(string $code, string $token = ''): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);

        $hash = $token !== '' ? $this->hashToken($token) : '';
        $player = $hash !== '' ? $room->players()->where('token', $hash)->first() : null;

        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('Join this room to view its state.');
        }

        $player->update(['last_seen_at' => now()]);

        $players = $room->players()
            ->whereNull('left_at')
            ->orderBy('id')
            ->get()
            ->map(fn (RoomPlayer $item): array => $this->playerPayload($item, $room, $hash))
            ->all();

        $isHost = hash_equals($room->host_token, $player->token);

        $you = [
            'id' => $player->id,
            'name' => $player->name,
            'host' => $isHost,
            'score' => (int) $player->score,
            'avatar' => $player->avatar ?: 'blue',
            'ready' => (bool) $player->ready_for_next,
            'micEnabled' => (bool) $player->mic_enabled,
            'privateNumbers' => $player->private_numbers ?? [],
            'submission' => $player->submission,
        ];

        $countdown = null;
        if ($room->started_at !== null && $room->ends_at !== null) {
            $countdown = [
                'startedAt' => $room->started_at->toIso8601String(),
                'endsAt' => $room->ends_at->toIso8601String(),
                'remainingSeconds' => max(0, $room->ends_at->getTimestamp() - now()->getTimestamp()),
            ];
        }

        $winner = null;
        if ($room->winner_name !== null && $room->winner_name !== '') {
            $winner = [
                'name' => $room->winner_name,
                'playerId' => $room->winner_player_id,
                'reason' => $room->winner_reason,
            ];
        }

        return [
            'code' => $room->code,
            'status' => $room->status,
            'serverNow' => now()->getTimestamp() * 1000,
            'settings' => GameSettings::fromArray($room->settings)->toArray(),
            'target' => in_array($room->status, [Room::STATUS_PLAYING, Room::STATUS_FINISHED], true)
                ? $room->target
                : null,
            'roundNumber' => (int) $room->round_number,
            'roundKind' => (string) $room->round_kind,
            'players' => $players,
            'countdown' => $countdown,
            'you' => $you,
            'winner' => $winner,
            'autoNext' => (bool) $room->autoplay_next,
            'nextRoundAt' => $room->autoplay_next && $room->updated_at !== null
                ? $room->updated_at->copy()->addSeconds(5)->toIso8601String()
                : null,
            'lastRound' => $this->lastRoundPayload($room),
            'expiresAt' => $room->expires_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function start(string $code, string $token): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertHost($room, $token);
        $this->assertStatus($room, [Room::STATUS_WAITING]);

        return DB::transaction(function () use ($room): array {
            $locked = Room::where('id', $room->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($locked);
            $this->assertStatus($locked, [Room::STATUS_WAITING]);

            $connected = $this->connectedPlayers($locked);
            if ($connected->count() < 2) {
                throw RoomException::conflict('need_players', 'At least two connected players are required.');
            }

            if ((int) $locked->round_number > 0) {
                $active = $locked->players()->whereNull('left_at')->get();
                if ($active->count() < 2 || $active->contains(fn (RoomPlayer $player): bool => ! $player->ready_for_next)) {
                    throw RoomException::conflict('not_all_ready', 'All players must be ready before the next round starts.');
                }
            }

            $settings = $this->settingsFor($locked, $connected->count());
            $roundNumber = (int) $locked->round_number + 1;
            $this->applyRound($locked, $connected, $settings, 'regular', $roundNumber);

            return [
                'status' => Room::STATUS_PLAYING,
                'roundNumber' => $roundNumber,
                'roundKind' => 'regular',
                'countdown' => [
                    'startedAt' => $locked->started_at->toIso8601String(),
                    'endsAt' => $locked->ends_at->toIso8601String(),
                    'remainingSeconds' => $settings->timeLimit,
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function submit(string $code, string $token, string $expression): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertStatus($room, [Room::STATUS_PLAYING]);

        if (now()->greaterThanOrEqualTo($room->ends_at)) {
            throw RoomException::conflict('time_expired', 'Time has expired for this round.');
        }

        $player = $this->playerFor($room, $token);
        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        if ($player->submission !== null) {
            throw RoomException::conflict('already_submitted', 'Your answer is already locked.');
        }

        $expression = trim($expression);
        if ($expression === '' || mb_strlen($expression) > 200) {
            throw new RoomException(422, 'invalid_expression', 'Enter an expression of up to 200 characters.');
        }

        $settings = GameSettings::fromArray($room->settings);
        // Non-exact calculations are allowed: the scoring service decides points from the distance.
        $result = $this->engine->validate($expression, $player->private_numbers ?? [], null, $settings);

        if (! $result->valid) {
            return array_merge($result->toArray(), ['locked' => false]);
        }

        DB::transaction(function () use ($player, $result, $expression): void {
            $locked = RoomPlayer::where('id', $player->id)->lockForUpdate()->firstOrFail();

            if ($locked->submission !== null) {
                throw RoomException::conflict('already_submitted', 'Your answer is already locked.');
            }

            $locked->update([
                'submission' => array_merge($result->toArray(), [
                    'expression' => $expression,
                    'submittedAt' => now()->toIso8601String(),
                ]),
            ]);
        });

        return [
            'valid' => true,
            'value' => $result->value,
            'locked' => true,
            'message' => 'Answer locked. Wait for the round to end.',
        ];
    }

    public function leave(string $code, string $token): void
    {
        $room = $this->findRoom($code);
        $player = $this->playerFor($room, $token);

        if ($player === null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        $player->update([
            'left_at' => now(),
            'mic_enabled' => false,
            'ready_for_next' => false,
            'private_numbers' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function setReady(string $code, string $token, bool $ready): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertStatus($room, [Room::STATUS_WAITING]);

        $player = $this->playerFor($room, $token);
        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        $player->update([
            'ready_for_next' => $ready,
            'last_seen_at' => now(),
        ]);

        $active = $room->players()->whereNull('left_at')->get();
        $allReady = $active->count() >= 2 && $active->every(fn (RoomPlayer $item): bool => (bool) $item->ready_for_next);

        if ($allReady) {
            $this->maybeStartReadyRound($room);
            $room->refresh();
        }

        return [
            'ready' => $ready,
            'allReady' => $allReady,
            'status' => $room->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function setMic(string $code, string $token, bool $enabled): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);

        $player = $this->playerFor($room, $token);
        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        $player->update([
            'mic_enabled' => $enabled,
            'last_seen_at' => now(),
        ]);

        return ['micEnabled' => $enabled];
    }

    /**
     * @return array<string, mixed>
     */
    public function sendSignal(string $code, string $token, int $toPlayerId, string $type, mixed $payload): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);

        $sender = $this->playerFor($room, $token);
        if ($sender === null || $sender->left_at !== null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        if (! in_array($type, ['offer', 'answer', 'ice'], true) || ! is_array($payload)) {
            throw new RoomException(422, 'invalid_signal', 'Invalid voice signaling message.');
        }

        $encoded = json_encode($payload);
        if ($encoded === false || strlen($encoded) > 30000) {
            throw new RoomException(422, 'invalid_signal', 'Voice signaling message is too large.');
        }

        $recipient = $room->players()
            ->where('id', $toPlayerId)
            ->whereNull('left_at')
            ->first();

        if ($recipient === null || $recipient->id === $sender->id) {
            throw new RoomException(422, 'invalid_signal', 'Voice recipient is not in this room.');
        }

        $signal = RoomSignal::create([
            'room_id' => $room->id,
            'from_player_id' => $sender->id,
            'to_player_id' => $recipient->id,
            'type' => $type,
            'payload' => $payload,
        ]);

        return ['id' => $signal->id];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function signals(string $code, string $token, int $after = 0): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);

        $player = $this->playerFor($room, $token);
        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('You are not a player in this room.');
        }

        return $room->signals()
            ->where('to_player_id', $player->id)
            ->where('id', '>', max(0, $after))
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (RoomSignal $signal): array => [
                'id' => $signal->id,
                'fromPlayerId' => $signal->from_player_id,
                'type' => $signal->type,
                'payload' => $signal->payload,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSettings(string $code, string $token, array $input): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertHost($room, $token);

        if ($room->status !== Room::STATUS_WAITING) {
            throw RoomException::conflict('settings_locked', 'Settings are locked while a round is active.');
        }

        $data = $room->settings ?? [];
        $aliases = [
            'playerCount' => ['playerCount', 'player_count', 'players'],
            'numbersPerPlayer' => ['numbersPerPlayer', 'numbers_per_player', 'numbers'],
            'timeLimit' => ['timeLimit', 'time_limit', 'seconds'],
            'targetLimit' => ['targetLimit', 'target_limit', 'target'],
            'operations' => ['operations', 'ops'],
            'requiredOperations' => ['requiredOperations', 'required_operations', 'required'],
            'difficulty' => ['difficulty'],
            'winCondition' => ['winCondition', 'win_condition', 'win'],
            'winValue' => ['winValue', 'win_value', 'winTarget'],
        ];

        foreach ($aliases as $target => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $input) && $input[$key] !== null && $input[$key] !== '') {
                    $data[$target] = $input[$key];
                    break;
                }
            }
        }

        $activeCount = max(2, $room->players()->whereNull('left_at')->count());
        $room->forceFill(['settings' => $data]);
        $settings = $this->settingsFor($room, $activeCount);
        $room->update(['settings' => $settings->toArray()]);

        return ['settings' => $settings->toArray()];
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelRound(string $code, string $token): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertHost($room, $token);
        $this->assertStatus($room, [Room::STATUS_PLAYING]);

        return DB::transaction(function () use ($code, $token): array {
            $locked = Room::where('code', $code)->lockForUpdate()->firstOrFail();
            $this->assertHost($locked, $token);
            $this->assertStatus($locked, [Room::STATUS_PLAYING]);

            $players = $locked->players()->whereNull('left_at')->orderBy('id')->get();
            $scoring = $this->scoring->score($players, (int) $locked->target);
            $this->recordRoundHistory($locked, $players, $scoring, true);

            $locked->players()->update([
                'private_numbers' => null,
                'submission' => null,
                'ready_for_next' => false,
            ]);
            $locked->update([
                'status' => Room::STATUS_WAITING,
                'round_kind' => 'regular',
                'tiebreak_attempt' => 0,
                'tiebreak_player_ids' => null,
                'autoplay_next' => false,
                'started_at' => null,
                'ends_at' => null,
                'expires_at' => now()->addHours(self::ROOM_LIFETIME_HOURS),
            ]);

            return ['status' => Room::STATUS_WAITING];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function endGame(string $code, string $token): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertHost($room, $token);
        $this->assertStatus($room, [Room::STATUS_WAITING, Room::STATUS_PLAYING]);

        return DB::transaction(function () use ($code, $token): array {
            $locked = Room::where('code', $code)->lockForUpdate()->firstOrFail();
            $this->assertHost($locked, $token);
            $this->assertStatus($locked, [Room::STATUS_WAITING, Room::STATUS_PLAYING]);

            if ($locked->status === Room::STATUS_PLAYING) {
                $players = $locked->players()->whereNull('left_at')->orderBy('id')->get();
                $scoring = $this->scoring->score($players, (int) $locked->target);
                $this->recordRoundHistory($locked, $players, $scoring, true);
                $locked->players()->update([
                    'private_numbers' => null,
                    'submission' => null,
                    'ready_for_next' => false,
                ]);
            }

            $winner = $this->manualWinner($locked);
            if ($winner['names'] !== []) {
                $this->declareWinner($locked, [
                    'playerId' => $winner['playerId'],
                    'names' => $winner['names'],
                    'reason' => 'ended',
                ]);
            } else {
                $locked->update([
                    'status' => Room::STATUS_FINISHED,
                    'winner_player_id' => null,
                    'winner_name' => null,
                    'winner_reason' => 'ended',
                    'autoplay_next' => false,
                    'expires_at' => now()->addMinutes(self::FINISH_LIFETIME_MINUTES),
                ]);
            }

            return [
                'status' => Room::STATUS_FINISHED,
                'winner' => $winner['names'] === [] ? null : [
                    'name' => implode(' & ', $winner['names']),
                    'playerId' => $winner['playerId'],
                    'reason' => 'ended',
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function resetRoom(string $code, string $token): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);
        $this->assertActive($room);
        $this->assertHost($room, $token);
        $this->assertStatus($room, [Room::STATUS_FINISHED]);

        return DB::transaction(function () use ($code, $token): array {
            $locked = Room::where('code', $code)->lockForUpdate()->firstOrFail();
            $this->assertHost($locked, $token);
            $this->assertStatus($locked, [Room::STATUS_FINISHED]);

            $locked->players()->update([
                'score' => 0,
                'private_numbers' => null,
                'submission' => null,
                'ready_for_next' => false,
            ]);

            $locked->update([
                'status' => Room::STATUS_WAITING,
                'round_number' => 0,
                'round_kind' => 'regular',
                'tiebreak_attempt' => 0,
                'tiebreak_player_ids' => null,
                'target' => null,
                'started_at' => null,
                'ends_at' => null,
                'winner_player_id' => null,
                'winner_name' => null,
                'winner_reason' => null,
                'autoplay_next' => false,
                'expires_at' => now()->addHours(self::ROOM_LIFETIME_HOURS),
            ]);

            return ['status' => Room::STATUS_WAITING];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function history(string $code, string $token): array
    {
        $room = $this->findRoom($code);
        $this->syncRoom($room);

        $player = $this->playerFor($room, $token);
        if ($player === null || $player->left_at !== null) {
            throw RoomException::forbidden('Join this room to view its history.');
        }

        $rounds = $room->rounds()
            ->latest('id')
            ->limit(20)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (GameRound $round): array => $this->roundPayload($round))
            ->all();

        $winner = null;
        if ($room->winner_name !== null && $room->winner_name !== '') {
            $winner = [
                'name' => $room->winner_name,
                'playerId' => $room->winner_player_id,
                'reason' => $room->winner_reason,
            ];
        }

        return [
            'rounds' => $rounds,
            'winner' => $winner,
            'roundCount' => $room->rounds()->count(),
        ];
    }

    private function finishRound(Room $room): void
    {
        DB::transaction(function () use ($room): void {
            $locked = Room::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Room::STATUS_PLAYING || now()->lessThan($locked->ends_at)) {
                return;
            }

            $players = $locked->players()->whereNull('left_at')->orderBy('id')->get();
            $scoring = $this->scoring->score($players, (int) $locked->target);

            $this->recordRoundHistory(
                $locked,
                $players,
                $scoring,
                ! $scoring['anySubmission'],
            );

            if (! $scoring['anySubmission']) {
                $this->applyRound(
                    $locked,
                    $players,
                    $this->settingsFor($locked, $players->count()),
                    (string) $locked->round_kind,
                    (int) $locked->round_number,
                );

                return;
            }

            foreach ($scoring['results'] as $result) {
                if ($result['points'] > 0) {
                    $locked->players()->where('id', $result['playerId'])
                        ->increment('score', $result['points']);
                }
            }

            $resultsByPlayerId = collect($scoring['results'])->keyBy('playerId');
            foreach ($players as $player) {
                if ($player->account_id === null) {
                    continue;
                }

                $result = $resultsByPlayerId->get($player->id);
                Account::where('id', $player->account_id)->increment('multiplayer_games_played');
                if ($result !== null && $result['points'] > 0) {
                    Account::where('id', $player->account_id)->increment('multiplayer_score', $result['points']);
                }
                if ($result !== null && ($result['outcome'] ?? null) === 'win') {
                    Account::where('id', $player->account_id)->increment('multiplayer_wins');
                }
            }

            $winner = $this->checkWinner($locked->refresh());
            if ($winner !== null) {
                $this->declareWinner($locked, $winner);

                return;
            }

            if ($scoring['tied'] && (int) $locked->tiebreak_attempt < self::MAX_TIEBREAKS) {
                $tiedIds = $scoring['bestIds'];
                $tiedPlayers = $players->whereIn('id', $tiedIds)->values();

                if ($tiedPlayers->count() > 1) {
                    $locked->update([
                        'tiebreak_attempt' => (int) $locked->tiebreak_attempt + 1,
                        'tiebreak_player_ids' => $tiedIds,
                    ]);
                    $this->applyRound(
                        $locked,
                        $tiedPlayers,
                        $this->settingsFor($locked, $tiedPlayers->count()),
                        'tiebreak',
                        (int) $locked->round_number,
                    );

                    return;
                }
            }

            if ($scoring['tied']) {
                $names = $players->whereIn('id', $scoring['bestIds'])
                    ->pluck('name')
                    ->implode(' & ');
                $this->declareWinner($locked, [
                    'playerId' => null,
                    'names' => [$names],
                    'reason' => 'tie',
                ]);

                return;
            }

            $locked->players()->update(['ready_for_next' => false]);
            $locked->update([
                'status' => Room::STATUS_WAITING,
                'round_kind' => 'regular',
                'ends_at' => null,
                'autoplay_next' => false,
                'expires_at' => now()->addHours(self::ROOM_LIFETIME_HOURS),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $scoring
     */
    private function recordRoundHistory(Room $room, Collection $players, array $scoring, bool $cancelled): void
    {
        $results = $scoring['results'];

        if ($cancelled) {
            $results = array_map(function (array $result): array {
                $result['points'] = 0;
                $result['best'] = false;
                $result['outcome'] = $result['submitted'] ? 'cancelled' : 'no_answer';

                return $result;
            }, $results);
        }

        GameRound::create([
            'room_id' => $room->id,
            'round_number' => (int) $room->round_number,
            'kind' => (string) $room->round_kind,
            'target' => (int) $room->target,
            'status' => $cancelled ? 'cancelled' : 'completed',
            'payload' => [
                'kind' => (string) $room->round_kind,
                'results' => $results,
                'tied' => (bool) $scoring['tied'],
                'anySubmission' => (bool) $scoring['anySubmission'],
                'exact' => (bool) $scoring['exact'],
            ],
        ]);

        $playersById = $players->keyBy('id');

        foreach ($results as $result) {
            $player = $playersById->get($result['playerId']);
            $submittedAt = $player?->submission['submittedAt'] ?? null;

            GameResearchRecord::create([
                'game_type' => 'multiplayer',
                'room_id' => $room->id,
                'computer_game_id' => null,
                'round_number' => (int) $room->round_number,
                'round_kind' => (string) $room->round_kind,
                'target' => (int) $room->target,
                'settings' => $room->settings,
                'player_name' => $result['name'],
                'player_type' => 'human',
                'avatar' => $player?->avatar ?: 'blue',
                'strategy_expression' => $result['expression'] ?? null,
                'submitted_value' => $result['value'],
                'distance' => $result['distance'],
                'exact' => (bool) ($result['exact'] ?? false),
                'best' => (bool) ($result['best'] ?? false) && ! $cancelled,
                'points' => (int) $result['points'],
                'outcome' => $result['outcome'],
                'submitted_at' => $submittedAt !== null ? Carbon::parse($submittedAt) : null,
            ]);
        }
    }

    /**
     * @return array{playerId: int|null, names: array<int, string>}
     */
    private function manualWinner(Room $room): array
    {
        $players = $room->players()->whereNull('left_at')->orderBy('id')->get();
        $bestScore = (int) $players->max(fn (RoomPlayer $player): int => $player->score);

        if ($bestScore <= 0) {
            return ['playerId' => null, 'names' => []];
        }

        $leaders = $players->filter(fn (RoomPlayer $player): bool => $player->score === $bestScore);

        return [
            'playerId' => $leaders->count() === 1 ? $leaders->first()->id : null,
            'names' => $leaders->pluck('name')->all(),
        ];
    }

    private function applyRound(
        Room $room,
        Collection $players,
        GameSettings $settings,
        string $kind,
        int $roundNumber
    ): void {
        try {
            $round = $this->engine->newRound($settings);
        } catch (Throwable) {
            throw new RoomException(500, 'generation_failed', 'A round could not be generated.');
        }

        $endsAt = now()->addSeconds($settings->timeLimit);
        $room->update([
            'status' => Room::STATUS_PLAYING,
            'settings' => $settings->toArray(),
            'round_number' => $roundNumber,
            'round_kind' => $kind,
            'autoplay_next' => false,
            'target' => $round->target,
            'started_at' => now(),
            'ends_at' => $endsAt,
            'expires_at' => $endsAt->copy()->addMinutes(self::FINISH_LIFETIME_MINUTES),
        ]);

        $room->players()->update(['private_numbers' => null, 'submission' => null, 'ready_for_next' => false]);

        foreach ($players as $index => $player) {
            $player->update([
                'private_numbers' => $round->players[$index]['numbers'] ?? [],
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function checkWinner(Room $room): ?array
    {
        $settings = GameSettings::fromArray($room->settings);
        $players = $room->players()->whereNull('left_at')->orderBy('id')->get();

        if ($players->isEmpty()) {
            return null;
        }

        if ($settings->winCondition === 'score') {
            $leader = $players->sortByDesc(fn (RoomPlayer $player): int => $player->score)->first();

            if ($leader !== null && $leader->score >= $settings->winValue) {
                return [
                    'playerId' => $leader->id,
                    'names' => [$leader->name],
                    'reason' => 'score',
                ];
            }

            return null;
        }

        if ($room->round_number >= $settings->winValue) {
            $bestScore = $players->max(fn (RoomPlayer $player): int => $player->score);
            $leaders = $players->filter(fn (RoomPlayer $player): bool => $player->score === $bestScore);

            return [
                'playerId' => $leaders->count() === 1 ? $leaders->first()->id : null,
                'names' => $leaders->pluck('name')->all(),
                'reason' => 'rounds',
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $winner
     */
    private function declareWinner(Room $room, array $winner): void
    {
        $room->update([
            'status' => Room::STATUS_FINISHED,
            'winner_player_id' => $winner['playerId'] ?? null,
            'winner_name' => implode(' & ', $winner['names']),
            'winner_reason' => $winner['reason'],
            'autoplay_next' => false,
            'expires_at' => now()->addMinutes(self::FINISH_LIFETIME_MINUTES),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastRoundPayload(Room $room): ?array
    {
        $round = $room->rounds()->latest('id')->first();

        return $round === null ? null : $this->roundPayload($round);
    }

    /**
     * @return array<string, mixed>
     */
    private function roundPayload(GameRound $round): array
    {
        $payload = $round->payload ?? [];

        return [
            'roundNumber' => (int) $round->round_number,
            'kind' => (string) $round->kind,
            'target' => (int) $round->target,
            'status' => (string) $round->status,
            'results' => $payload['results'] ?? [],
            'tied' => (bool) ($payload['tied'] ?? false),
            'anySubmission' => (bool) ($payload['anySubmission'] ?? false),
            'createdAt' => $round->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function playerPayload(RoomPlayer $player, Room $room, string $hash): array
    {
        return [
            'id' => $player->id,
            'name' => $player->name,
            'avatar' => $player->avatar ?: 'blue',
            'score' => (int) $player->score,
            'host' => hash_equals($room->host_token, $player->token),
            'you' => $hash !== '' && hash_equals($player->token, $hash),
            'connected' => $player->last_seen_at !== null
                && $player->last_seen_at->greaterThanOrEqualTo(now()->subSeconds(self::DISCONNECT_SECONDS)),
            'submitted' => $player->submission !== null,
            'ready' => (bool) $player->ready_for_next,
            'micEnabled' => (bool) $player->mic_enabled,
        ];
    }

    private function syncRoom(Room $room): void
    {
        if ($room->status !== Room::STATUS_EXPIRED && now()->greaterThanOrEqualTo($room->expires_at)) {
            $room->update(['status' => Room::STATUS_EXPIRED]);
            $room->players()->update(['private_numbers' => null]);

            return;
        }

        if ($room->status === Room::STATUS_PLAYING
            && $room->ends_at !== null
            && now()->greaterThanOrEqualTo($room->ends_at)) {
            $this->finishRound($room);
            $room->refresh();

            return;
        }

        if ($room->status === Room::STATUS_WAITING) {
            if ((int) $room->round_number > 0 && $this->maybeStartReadyRound($room)) {
                $room->refresh();

                if ($room->status === Room::STATUS_PLAYING) {
                    return;
                }
            }

            $host = $room->players()->where('token', $room->host_token)->first();

            if ($host === null
                || ($host->left_at === null
                    && $host->last_seen_at !== null
                    && $host->last_seen_at->lessThan(now()->subSeconds(self::HOST_GRACE_SECONDS)))) {
                $candidate = $this->connectedPlayers($room)
                    ->where('token', '!=', $room->host_token)
                    ->sortByDesc('last_seen_at')
                    ->first();

                if ($candidate !== null) {
                    $room->update(['host_token' => $candidate->token]);
                }
            }
        }
    }

    private function maybeStartReadyRound(Room $room): bool
    {
        try {
            return DB::transaction(function () use ($room): bool {
                $locked = Room::where('id', $room->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== Room::STATUS_WAITING || (int) $locked->round_number === 0) {
                    return false;
                }

                $active = $locked->players()->whereNull('left_at')->orderBy('id')->get();
                if ($active->count() < 2
                    || $active->contains(fn (RoomPlayer $player): bool => ! $player->ready_for_next)) {
                    return false;
                }

                $settings = $this->settingsFor($locked, $active->count());
                $this->applyRound(
                    $locked,
                    $active,
                    $settings,
                    'regular',
                    (int) $locked->round_number + 1,
                );

                return true;
            });
        } catch (Throwable) {
            return false;
        }
    }

    private function findRoom(string $code): Room
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)) ?? '');
        $room = Room::where('code', $code)->first();

        if ($room === null) {
            throw RoomException::notFound();
        }

        return $room;
    }

    private function assertActive(Room $room): void
    {
        if ($room->status === Room::STATUS_EXPIRED || now()->greaterThanOrEqualTo($room->expires_at)) {
            throw RoomException::expired();
        }
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function assertStatus(Room $room, array $statuses): void
    {
        if (! in_array($room->status, $statuses, true)) {
            throw RoomException::conflict(
                'invalid_status',
                'This action is not available while the room is '.$room->status.'.'
            );
        }
    }

    private function assertHost(Room $room, string $token): void
    {
        if ($token === '' || ! hash_equals($room->host_token, $this->hashToken($token))) {
            throw RoomException::forbidden('Only the host can start the game.');
        }
    }

    private function playerFor(Room $room, string $token): ?RoomPlayer
    {
        if ($token === '') {
            return null;
        }

        return $room->players()->where('token', $this->hashToken($token))->first();
    }

    private function connectedPlayers(Room $room)
    {
        return $room->players()
            ->whereNull('left_at')
            ->where('last_seen_at', '>=', now()->subSeconds(self::DISCONNECT_SECONDS))
            ->orderBy('id')
            ->get();
    }

    private function settingsFor(Room $room, int $playerCount): GameSettings
    {
        $data = $room->settings ?? [];
        $data['playerCount'] = $playerCount;

        if ($playerCount < 3 && ($data['requiredOperations'] ?? 'any') === 'at_least_two') {
            $data['requiredOperations'] = 'any';
        }

        $operationCount = count($data['operations'] ?? []);
        if ($playerCount - 1 < $operationCount && ($data['requiredOperations'] ?? 'any') === 'all') {
            $data['requiredOperations'] = 'any';
        }

        return GameSettings::fromArray($data);
    }

    private function validateName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', mb_substr($name, 0, 50)) ?? '');

        if ($name === '') {
            throw new RoomException(422, 'invalid_name', 'Enter a player name.');
        }

        return $name;
    }

    private function validateAvatar(string $avatar): string
    {
        $avatar = mb_strtolower(trim($avatar));

        return in_array($avatar, ['blue', 'purple', 'cyan', 'yellow', 'green'], true) ? $avatar : 'blue';
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @throws RandomException
     */
    private function newToken(): string
    {
        return bin2hex(random_bytes(24));
    }

    /**
     * @throws RandomException
     */
    private function newCode(): string
    {
        for ($attempt = 0; $attempt < 100; $attempt += 1) {
            $code = '';
            for ($i = 0; $i < 6; $i += 1) {
                $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
            }

            if (! Room::where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Could not generate a unique room code.');
    }
}
