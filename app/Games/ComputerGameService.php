<?php

namespace App\Games;

use App\Models\Account;
use App\Models\ComputerGame;
use App\Models\ComputerMatch;
use App\Models\GameResearchRecord;
use App\Multiplayer\RoomException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\RandomException;

final class ComputerGameService
{
    private const BITS = ['+' => 1, '-' => 2, '*' => 4, '/' => 8];

    public function __construct(
        private readonly GameEngine $engine,
        private readonly ExpressionSolver $solver = new ExpressionSolver,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws RandomException
     */
    public function create(Account $account, array $input): ComputerGame
    {
        $match = $this->buildMatch($account, $input);

        return ComputerGame::findOrFail($match->current_game_id);
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws RandomException
     */
    public function createMatch(Account $account, array $input): ComputerMatch
    {
        return $this->buildMatch($account, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws RandomException
     */
    private function buildMatch(Account $account, array $input): ComputerMatch
    {
        $settingsData = isset($input['settings']) && is_array($input['settings'])
            ? $input['settings']
            : $input;

        foreach ($input as $key => $value) {
            if ($key !== 'settings' && ! array_key_exists($key, $settingsData)) {
                $settingsData[$key] = $value;
            }
        }

        $computerCount = $this->computerCount($input, $settingsData);
        $settingsData['playerCount'] = 1 + $computerCount;
        unset($settingsData['computers'], $settingsData['computerCount'], $settingsData['numComputers'], $settingsData['opponents']);

        $settings = GameSettings::fromHostInput($settingsData);

        $definitions = [];
        for ($index = 0; $index < $computerCount; $index += 1) {
            $definition = $this->opponentDefinition($index);
            $definitions[] = [
                'name' => $definition['name'],
                'avatar' => $definition['avatar'],
                'difficulty' => $settings->difficulty,
            ];
        }

        return DB::transaction(function () use ($account, $definitions, $settings): ComputerMatch {
            $match = ComputerMatch::create([
                'account_id' => $account->id,
                'settings' => $settings->toArray(),
                'opponents' => $definitions,
                'opponent_scores' => array_fill(0, count($definitions), 0),
                'human_score' => 0,
                'status' => 'playing',
                'round_number' => 1,
            ]);

            $game = $this->createRound($match, $settings, $definitions, 1);
            $match->update(['current_game_id' => $game->id]);

            return $match->refresh();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $definitions
     *
     * @throws RandomException
     */
    private function createRound(ComputerMatch $match, GameSettings $settings, array $definitions, int $roundNumber): ComputerGame
    {
        $round = $this->engine->newRound($settings);
        [$exactProbability, $delayRatio] = $this->computerSkill($settings->difficulty);

        $startedAt = now();
        $delaySeconds = max(1, (int) floor($settings->timeLimit * $delayRatio));
        $opponents = [];

        foreach ($definitions as $index => $definition) {
            $computerPlayer = $round->players[$index + 1];
            $opponents[] = [
                'name' => $definition['name'],
                'avatar' => $definition['avatar'],
                'difficulty' => $definition['difficulty'] ?? $settings->difficulty,
                'numbers' => $computerPlayer['numbers'],
                'value' => $this->chooseComputerValue(
                    $computerPlayer['numbers'],
                    $round->target,
                    $settings,
                    $exactProbability,
                ),
                'answerAt' => $startedAt->copy()->addSeconds($delaySeconds)->toIso8601String(),
            ];
        }

        return ComputerGame::create([
            'account_id' => $match->account_id,
            'match_id' => $match->id,
            'round_number' => $roundNumber,
            'target' => $round->target,
            'player_numbers' => $round->players[0]['numbers'],
            'computer_numbers' => $opponents[0]['numbers'],
            'computer_value' => $opponents[0]['value'],
            'computer_answer_at' => Carbon::parse($opponents[0]['answerAt']),
            'status' => 'playing',
            'settings' => $settings->toArray(),
            'opponents' => $opponents,
            'started_at' => $startedAt,
            'ends_at' => $startedAt->copy()->addSeconds($settings->timeLimit),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getMatch(Account $account, int $id): array
    {
        $match = ComputerMatch::where('id', $id)
            ->where('account_id', $account->id)
            ->first();

        if ($match === null) {
            throw new RoomException(404, 'computer_match_not_found', 'That computer match was not found.');
        }

        $this->syncMatch($match);

        return $this->matchPayload($match->refresh());
    }

    /**
     * @return array<string, mixed>
     */
    public function continueMatch(Account $account, int $id): array
    {
        $match = $this->findMatchForAccount($account, $id);
        $this->syncMatch($match);

        return DB::transaction(function () use ($match): array {
            $locked = ComputerMatch::where('id', $match->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'playing') {
                return $this->matchPayload($locked);
            }

            if ($locked->status !== 'intermission') {
                throw RoomException::conflict('match_finished', 'This computer match has already finished.');
            }

            $settings = GameSettings::fromArray($locked->settings);
            $nextRoundNumber = (int) $locked->round_number + 1;
            $game = $this->createRound($locked, $settings, $locked->opponents ?? [], $nextRoundNumber);

            $locked->update([
                'status' => 'playing',
                'round_number' => $nextRoundNumber,
                'current_game_id' => $game->id,
                'next_round_at' => null,
            ]);

            return $this->matchPayload($locked->refresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function quitMatch(Account $account, int $id): array
    {
        $match = $this->findMatchForAccount($account, $id);
        $this->syncMatch($match);

        return DB::transaction(function () use ($match): array {
            $locked = ComputerMatch::where('id', $match->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'finished' || $locked->status === 'abandoned') {
                return $this->matchPayload($locked);
            }

            if ($locked->status === 'playing' && $locked->current_game_id !== null) {
                $game = ComputerGame::where('id', $locked->current_game_id)->lockForUpdate()->first();

                if ($game !== null && $game->status === 'playing') {
                    $game->update([
                        'status' => 'finished',
                        'outcome' => 'abandoned',
                        'points' => 0,
                        'finished_at' => now(),
                    ]);
                }
            }

            $locked->update([
                'status' => 'abandoned',
                'next_round_at' => null,
                'finished_at' => now(),
            ]);

            return $this->matchPayload($locked->refresh());
        });
    }

    private function findMatchForAccount(Account $account, int $id): ComputerMatch
    {
        $match = ComputerMatch::where('id', $id)
            ->where('account_id', $account->id)
            ->first();

        if ($match === null) {
            throw new RoomException(404, 'computer_match_not_found', 'That computer match was not found.');
        }

        return $match;
    }

    /**
     * @return array<string, mixed>
     */
    public function get(Account $account, int $id): array
    {
        $game = $this->findForAccount($account, $id);
        $this->sync($game);

        return $this->payload($game->refresh());
    }

    /**
     * @return array<string, mixed>
     */
    public function submit(Account $account, int $id, string $expression): array
    {
        $game = $this->findForAccount($account, $id);
        $this->sync($game);
        $game->refresh();

        if ($game->status !== 'playing') {
            throw RoomException::conflict('game_finished', 'This computer game has already finished.');
        }

        if ($game->human_expression !== null) {
            throw RoomException::conflict('already_submitted', 'Your answer is already locked.');
        }

        $expression = trim($expression);
        if ($expression === '' || mb_strlen($expression) > 200) {
            throw new RoomException(422, 'invalid_expression', 'Enter an expression of up to 200 characters.');
        }

        $settings = GameSettings::fromArray($game->settings);
        $result = $this->engine->validate($expression, $game->player_numbers ?? [], null, $settings);

        if (! $result->valid) {
            return array_merge($result->toArray(), ['locked' => false]);
        }

        DB::transaction(function () use ($game, $expression, $result): void {
            $locked = ComputerGame::where('id', $game->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'playing') {
                throw RoomException::conflict('game_finished', 'This computer game has already finished.');
            }

            if ($locked->human_expression !== null) {
                throw RoomException::conflict('already_submitted', 'Your answer is already locked.');
            }

            $locked->update([
                'human_expression' => $expression,
                'human_value' => $result->value,
            ]);

            $opponents = $this->effectiveOpponents($locked);
            $allAnswered = $opponents === [] || now()->greaterThanOrEqualTo($this->maxAnswerAt($opponents));
            $humanExact = $result->value === (int) $locked->target;

            if ($humanExact || $allAnswered) {
                $this->finalizeLocked($locked);
            }
        });

        return $this->payload($game->refresh());
    }

    private function sync(ComputerGame $game): void
    {
        if ($game->status !== 'playing') {
            return;
        }

        $expired = now()->greaterThanOrEqualTo($game->ends_at);
        $submittedAndAnswered = $game->human_expression !== null
            && now()->greaterThanOrEqualTo($this->maxAnswerAt($this->effectiveOpponents($game)));

        if ($expired || $submittedAndAnswered) {
            DB::transaction(function () use ($game): void {
                $locked = ComputerGame::where('id', $game->id)->lockForUpdate()->firstOrFail();
                $this->finalizeLocked($locked);
            });
        }
    }

    private function finalizeLocked(ComputerGame $game): void
    {
        if ($game->status !== 'playing') {
            return;
        }

        $target = (int) $game->target;
        $opponents = $this->effectiveOpponents($game);
        $computerDistances = array_map(
            fn (array $opponent): int => abs((int) $opponent['value'] - $target),
            $opponents,
        );
        $bestComputerDistance = $computerDistances === [] ? PHP_INT_MAX : min($computerDistances);
        $humanValue = $game->human_value === null ? null : (int) $game->human_value;
        $humanDistance = $humanValue === null ? null : abs($humanValue - $target);

        if ($humanValue !== null && $humanDistance === 0) {
            $points = 2;
            $outcome = $bestComputerDistance === 0 ? 'draw' : 'win';
        } elseif ($humanValue !== null && $humanDistance < $bestComputerDistance) {
            $points = 1;
            $outcome = 'win';
        } elseif ($humanValue !== null && $humanDistance === $bestComputerDistance) {
            $points = 1;
            $outcome = 'draw';
        } else {
            $points = 0;
            $outcome = 'loss';
        }

        $game->update([
            'status' => 'finished',
            'points' => $points,
            'outcome' => $outcome,
            'finished_at' => now(),
        ]);

        $account = Account::where('id', $game->account_id)->lockForUpdate()->firstOrFail();
        $account->increment('computer_score', $points);
        $account->increment('computer_games_played');
        if ($outcome === 'win') {
            $account->increment('computer_wins');
        }

        if ($game->match_id !== null) {
            $allDistances = $computerDistances;
            if ($humanDistance !== null) {
                $allDistances[] = $humanDistance;
            }
            $bestDistance = $allDistances === [] ? null : min($allDistances);
            $opponentPoints = array_map(
                fn (int $distance): int => $distance === 0 ? 2 : ($distance === $bestDistance ? 1 : 0),
                $computerDistances,
            );

            $match = ComputerMatch::where('id', $game->match_id)->lockForUpdate()->firstOrFail();
            $opponentScores = $match->opponent_scores ?? [];
            foreach ($opponentPoints as $index => $opponentPoint) {
                $opponentScores[$index] = ($opponentScores[$index] ?? 0) + $opponentPoint;
            }
            $humanScore = (int) $match->human_score + $points;
            $scores = [['name' => $account->username, 'type' => 'human', 'score' => $humanScore]];
            foreach (($match->opponents ?? []) as $index => $definition) {
                $scores[] = [
                    'name' => $definition['name'],
                    'type' => 'computer',
                    'score' => (int) ($opponentScores[$index] ?? 0),
                ];
            }

            $settings = GameSettings::fromArray($game->settings);
            $shouldEnd = $settings->winCondition === 'score'
                ? max(array_column($scores, 'score')) >= $settings->winValue
                : (int) $game->round_number >= $settings->winValue;

            if ($shouldEnd) {
                $bestScore = max(array_column($scores, 'score'));
                $leaders = array_values(array_filter(
                    $scores,
                    fn (array $score): bool => $score['score'] === $bestScore,
                ));

                $match->update([
                    'status' => 'finished',
                    'human_score' => $humanScore,
                    'opponent_scores' => $opponentScores,
                    'winner_name' => implode(' & ', array_column($leaders, 'name')),
                    'winner_type' => count($leaders) > 1 ? 'tie' : $leaders[0]['type'],
                    'next_round_at' => null,
                    'finished_at' => now(),
                ]);
            } else {
                $match->update([
                    'status' => 'intermission',
                    'human_score' => $humanScore,
                    'opponent_scores' => $opponentScores,
                    'next_round_at' => null,
                ]);
            }
        }

        $this->recordResearch($game, $account, $opponents, $points, $outcome, $humanDistance, $bestComputerDistance);
    }

    private function syncMatch(ComputerMatch $match): void
    {
        for ($attempt = 0; $attempt < 3; $attempt += 1) {
            $match->refresh();

            if ($match->status === 'playing' && $match->current_game_id !== null) {
                $game = ComputerGame::find($match->current_game_id);
                if ($game !== null) {
                    $this->sync($game);
                    $match->refresh();
                }
            }

            if ($match->status !== 'intermission'
                || $match->next_round_at === null
                || now()->lessThan($match->next_round_at)) {
                return;
            }

            try {
                DB::transaction(function () use ($match): void {
                    $locked = ComputerMatch::where('id', $match->id)->lockForUpdate()->firstOrFail();

                    if ($locked->status !== 'intermission' || $locked->next_round_at === null || now()->lessThan($locked->next_round_at)) {
                        return;
                    }

                    $settings = GameSettings::fromArray($locked->settings);
                    $nextRoundNumber = (int) $locked->round_number + 1;
                    $game = $this->createRound($locked, $settings, $locked->opponents ?? [], $nextRoundNumber);

                    $locked->update([
                        'status' => 'playing',
                        'round_number' => $nextRoundNumber,
                        'current_game_id' => $game->id,
                        'next_round_at' => null,
                    ]);
                });
            } catch (Throwable) {
                $match->update(['next_round_at' => now()->addSeconds(30)]);

                return;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function matchPayload(ComputerMatch $match): array
    {
        $game = $match->current_game_id !== null
            ? ComputerGame::find($match->current_game_id)
            : null;

        return [
            'id' => $match->id,
            'status' => $match->status,
            'roundNumber' => (int) $match->round_number,
            'humanScore' => (int) $match->human_score,
            'opponents' => collect($match->opponents ?? [])->map(function (array $definition, int $index) use ($match): array {
                return [
                    'name' => $definition['name'],
                    'avatar' => $definition['avatar'] ?? 'purple',
                    'difficulty' => $definition['difficulty'] ?? 'balanced',
                    'score' => (int) ($match->opponent_scores[$index] ?? 0),
                ];
            })->values()->all(),
            'winnerName' => $match->winner_name,
            'winnerType' => $match->winner_type,
            'nextRoundAt' => $match->next_round_at?->toIso8601String(),
            'serverNow' => now()->getTimestamp() * 1000,
            'game' => $game === null ? null : $this->payload($game),
        ];
    }

    private function findForAccount(Account $account, int $id): ComputerGame
    {
        $game = ComputerGame::where('id', $id)
            ->where('account_id', $account->id)
            ->first();

        if ($game === null) {
            throw new RoomException(404, 'computer_game_not_found', 'That computer game was not found.');
        }

        return $game;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ComputerGame $game): array
    {
        $finished = $game->status === 'finished';
        $target = (int) $game->target;
        $opponents = $this->effectiveOpponents($game);
        $firstOpponent = $opponents[0] ?? ['value' => (int) $game->computer_value, 'answerAt' => $game->computer_answer_at];
        $computerValue = (int) $firstOpponent['value'];
        $humanValue = $game->human_value === null ? null : (int) $game->human_value;
        $humanDistance = $humanValue === null ? null : abs($humanValue - $target);

        $distances = array_map(
            fn (array $opponent): int => abs((int) $opponent['value'] - $target),
            $opponents,
        );
        if ($humanDistance !== null) {
            $distances[] = $humanDistance;
        }
        $bestDistance = $distances === [] ? null : min($distances);

        $opponentPayload = array_map(function (array $opponent) use ($finished, $target, $bestDistance): array {
            $value = (int) $opponent['value'];
            $distance = abs($value - $target);
            $points = 0;
            $outcome = null;

            if ($finished) {
                $points = $distance === 0 ? 2 : ($distance === $bestDistance ? 1 : 0);
                $outcome = $distance === 0 ? 'exact' : ($distance === $bestDistance ? 'closest' : 'not_best');
            }

            return [
                'name' => $opponent['name'],
                'avatar' => $opponent['avatar'],
                'difficulty' => $opponent['difficulty'],
                'answered' => $finished || now()->greaterThanOrEqualTo($this->answerAt($opponent)),
                'numbers' => $finished ? ($opponent['numbers'] ?? []) : null,
                'value' => $finished ? $value : null,
                'distance' => $finished ? $distance : null,
                'points' => $finished ? $points : null,
                'outcome' => $outcome,
            ];
        }, $opponents);

        return [
            'id' => $game->id,
            'matchId' => $game->match_id,
            'roundNumber' => (int) $game->round_number,
            'status' => $game->status,
            'target' => $target,
            'numbers' => $game->player_numbers ?? [],
            'opponents' => $opponentPayload,
            'settings' => GameSettings::fromArray($game->settings)->toArray(),
            'serverNow' => now()->getTimestamp() * 1000,
            'countdown' => [
                'startedAt' => $game->started_at->toIso8601String(),
                'endsAt' => $game->ends_at->toIso8601String(),
                'computerAnswerAt' => $this->answerAt($firstOpponent)->toIso8601String(),
                'remainingSeconds' => max(0, $game->ends_at->getTimestamp() - now()->getTimestamp()),
            ],
            'locked' => $game->human_expression !== null,
            'submission' => $game->human_expression === null ? null : [
                'expression' => $game->human_expression,
                'value' => $humanValue,
            ],
            'result' => $finished ? [
                'outcome' => $game->outcome,
                'points' => (int) $game->points,
                'humanValue' => $humanValue,
                'humanDistance' => $humanDistance,
                'computerValue' => $computerValue,
                'computerDistance' => abs($computerValue - $target),
                'opponents' => $opponentPayload,
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $settingsData
     */
    private function computerCount(array $input, array $settingsData): int
    {
        foreach (['computers', 'computerCount', 'numComputers', 'opponents'] as $key) {
            $value = $input[$key] ?? $settingsData[$key] ?? null;
            if (is_array($value)) {
                return max(1, min(4, count($value)));
            }
            if (is_numeric($value)) {
                return max(1, min(4, (int) $value));
            }
        }

        return 1;
    }

    /**
     * @return array{name: string, avatar: string}
     */
    private function opponentDefinition(int $index): array
    {
        $definitions = [
            ['name' => 'CPU Nova', 'avatar' => 'purple'],
            ['name' => 'CPU Pixel', 'avatar' => 'cyan'],
            ['name' => 'CPU Byte', 'avatar' => 'yellow'],
            ['name' => 'CPU Orbit', 'avatar' => 'green'],
        ];

        return $definitions[$index] ?? ['name' => 'Computer', 'avatar' => 'blue'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function effectiveOpponents(ComputerGame $game): array
    {
        $opponents = $game->opponents;

        if (is_array($opponents) && $opponents !== []) {
            return array_values(array_map(function (array $opponent): array {
                return [
                    'name' => (string) ($opponent['name'] ?? 'Computer'),
                    'avatar' => (string) ($opponent['avatar'] ?? 'blue'),
                    'difficulty' => (string) ($opponent['difficulty'] ?? ($game->settings['difficulty'] ?? 'balanced')),
                    'numbers' => $opponent['numbers'] ?? [],
                    'value' => (int) ($opponent['value'] ?? $game->computer_value),
                    'answerAt' => $opponent['answerAt'] ?? $game->computer_answer_at?->toIso8601String(),
                ];
            }, $opponents));
        }

        return [[
            'name' => 'CPU Nova',
            'avatar' => 'purple',
            'difficulty' => (string) ($game->settings['difficulty'] ?? 'balanced'),
            'numbers' => $game->computer_numbers ?? [],
            'value' => (int) $game->computer_value,
            'answerAt' => $game->computer_answer_at?->toIso8601String(),
        ]];
    }

    /**
     * @param  array<string, mixed>  $opponent
     */
    private function answerAt(array $opponent): Carbon
    {
        $value = $opponent['answerAt'] ?? null;

        return $value instanceof Carbon ? $value : Carbon::parse((string) $value);
    }

    /**
     * @param  array<int, array<string, mixed>>  $opponents
     */
    private function maxAnswerAt(array $opponents): Carbon
    {
        $latest = Carbon::parse('1970-01-01 00:00:00');

        foreach ($opponents as $opponent) {
            $answerAt = $this->answerAt($opponent);
            if ($answerAt->greaterThan($latest)) {
                $latest = $answerAt;
            }
        }

        return $latest;
    }

    /**
     * @param  array<int, array<string, mixed>>  $opponents
     */
    private function recordResearch(
        ComputerGame $game,
        Account $account,
        array $opponents,
        int $humanPoints,
        string $humanOutcome,
        ?int $humanDistance,
        int $bestComputerDistance,
    ): void {
        $target = (int) $game->target;
        $humanValue = $game->human_value === null ? null : (int) $game->human_value;
        $allDistances = $humanDistance !== null ? [$humanDistance] : [];

        foreach ($opponents as $opponent) {
            $allDistances[] = abs((int) $opponent['value'] - $target);
        }
        $bestDistance = $allDistances === [] ? null : min($allDistances);

        GameResearchRecord::create([
            'game_type' => 'computer',
            'room_id' => null,
            'computer_game_id' => $game->id,
            'round_number' => 1,
            'round_kind' => 'regular',
            'target' => $target,
            'settings' => $game->settings,
            'player_name' => $account->username,
            'player_type' => 'human',
            'avatar' => 'blue',
            'strategy_expression' => $game->human_expression,
            'submitted_value' => $humanValue,
            'distance' => $humanDistance,
            'exact' => $humanDistance === 0,
            'best' => $humanPoints > 0,
            'points' => $humanPoints,
            'outcome' => $humanOutcome,
            'submitted_at' => $game->finished_at,
        ]);

        foreach ($opponents as $opponent) {
            $value = (int) $opponent['value'];
            $distance = abs($value - $target);
            $points = $distance === 0 ? 2 : ($distance === $bestDistance ? 1 : 0);

            GameResearchRecord::create([
                'game_type' => 'computer',
                'room_id' => null,
                'computer_game_id' => $game->id,
                'round_number' => 1,
                'round_kind' => 'regular',
                'target' => $target,
                'settings' => $game->settings,
                'player_name' => $opponent['name'],
                'player_type' => 'computer',
                'avatar' => $opponent['avatar'],
                'strategy_expression' => null,
                'submitted_value' => $value,
                'distance' => $distance,
                'exact' => $distance === 0,
                'best' => $points > 0,
                'points' => $points,
                'outcome' => $distance === 0 ? 'exact' : ($distance === $bestDistance ? 'closest' : 'not_best'),
                'submitted_at' => $this->answerAt($opponent),
            ]);
        }
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function computerSkill(string $difficulty): array
    {
        return match ($difficulty) {
            'easy' => [0.45, 0.75],
            'challenging' => [0.85, 0.35],
            'random' => $this->randomSkill(),
            default => [0.65, 0.55],
        };
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function randomSkill(): array
    {
        $probability = random_int(45, 85) / 100;

        return [$probability, max(0.25, min(0.8, 1.15 - $probability))];
    }

    /**
     * @param  array<int, int>  $numbers
     *
     * @throws RandomException
     */
    private function chooseComputerValue(array $numbers, int $target, GameSettings $settings, float $exactProbability): int
    {
        $exact = random_int(1, 100) <= (int) round($exactProbability * 100);

        if ($exact) {
            return $target;
        }

        $reachable = $this->reachableValues($numbers, $settings);
        $nonExact = array_values(array_filter(
            $reachable,
            fn (int $value): bool => $value !== $target
        ));

        if ($nonExact === []) {
            return $target;
        }

        $bestDistance = min(array_map(
            fn (int $value): int => abs($value - $target),
            $nonExact
        ));

        $closest = array_values(array_filter(
            $nonExact,
            fn (int $value): bool => abs($value - $target) === $bestDistance
        ));

        return $closest[random_int(0, count($closest) - 1)];
    }

    /**
     * @param  array<int, int>  $numbers
     * @return array<int, int>
     */
    private function reachableValues(array $numbers, GameSettings $settings): array
    {
        $solutions = $this->solver->solutions($numbers, $settings->operations);
        $fullMask = 0;
        foreach ($settings->operations as $operation) {
            $fullMask |= self::BITS[$operation] ?? 0;
        }

        $values = [];
        foreach ($solutions as $value => $masks) {
            foreach (array_keys($masks) as $mask) {
                if ($this->satisfies((int) $mask, $fullMask, $settings->requiredOperations)) {
                    $values[] = (int) $value;
                    break;
                }
            }
        }

        return $values;
    }

    private function satisfies(int $mask, int $fullMask, string $required): bool
    {
        return match ($required) {
            'all' => $mask === $fullMask,
            'at_least_two' => substr_count(decbin($mask), '1') >= 2,
            default => true,
        };
    }
}
