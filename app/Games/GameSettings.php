<?php

namespace App\Games;

use InvalidArgumentException;

final class GameSettings
{
    public const OPERATIONS = ['+', '-', '*', '/'];

    public const DIFFICULTIES = ['easy', 'balanced', 'challenging', 'random'];

    public const REQUIRED_MODES = ['any', 'all', 'at_least_two'];

    public const PLAYER_COUNTS = [2, 3, 4, 5];

    public const NUMBER_COUNTS = [2, 3, 4, 5];

    public const TIME_LIMITS = [10, 15, 30, 45, 60];

    public const TARGET_LIMITS = [10, 20, 50, 100];

    public const SCORE_OPTIONS = [5, 10, 15, 20];

    public const ROUND_OPTIONS = [3, 5, 10];

    public function __construct(
        public readonly int $playerCount,
        public readonly int $numbersPerPlayer,
        public readonly int $timeLimit,
        public readonly int $targetLimit,
        public readonly array $operations,
        public readonly string $requiredOperations,
        public readonly string $difficulty,
        public readonly string $winCondition,
        public readonly int $winValue,
    ) {}

    public static function presets(): array
    {
        return [
            'easy' => [
                'playerCount' => 2,
                'numbersPerPlayer' => 2,
                'timeLimit' => 60,
                'targetLimit' => 10,
                'operations' => ['+', '-'],
                'requiredOperations' => 'any',
                'difficulty' => 'easy',
                'winCondition' => 'rounds',
                'winValue' => 3,
            ],
            'balanced' => [
                'playerCount' => 3,
                'numbersPerPlayer' => 3,
                'timeLimit' => 30,
                'targetLimit' => 20,
                'operations' => ['+', '-', '*'],
                'requiredOperations' => 'at_least_two',
                'difficulty' => 'balanced',
                'winCondition' => 'rounds',
                'winValue' => 5,
            ],
            'challenging' => [
                'playerCount' => 5,
                'numbersPerPlayer' => 5,
                'timeLimit' => 15,
                'targetLimit' => 100,
                'operations' => ['+', '-', '*', '/'],
                'requiredOperations' => 'all',
                'difficulty' => 'challenging',
                'winCondition' => 'score',
                'winValue' => 10,
            ],
        ];
    }

    public static function forDifficulty(string $difficulty): self
    {
        $difficulty = strtolower(trim($difficulty));

        if (! in_array($difficulty, self::DIFFICULTIES, true)) {
            throw new InvalidArgumentException("Unknown difficulty: {$difficulty}.");
        }

        $source = $difficulty;
        if ($source === 'random') {
            $keys = array_keys(self::presets());
            $source = $keys[random_int(0, count($keys) - 1)];
        }

        $preset = self::presets()[$source];
        $preset['difficulty'] = $difficulty;

        return self::fromArray($preset);
    }

    public static function fromHostInput(array $input): self
    {
        $difficulty = strtolower(trim((string) ($input['difficulty'] ?? 'balanced')));
        $values = self::forDifficulty($difficulty)->toArray();

        $aliases = [
            'playerCount' => ['playerCount', 'player_count', 'players'],
            'numbersPerPlayer' => ['numbersPerPlayer', 'numbers_per_player', 'numbers'],
            'timeLimit' => ['timeLimit', 'time_limit', 'seconds'],
            'targetLimit' => ['targetLimit', 'target_limit', 'target'],
            'operations' => ['operations', 'ops'],
            'requiredOperations' => ['requiredOperations', 'required_operations', 'required'],
            'winCondition' => ['winCondition', 'win_condition', 'win'],
            'winValue' => ['winValue', 'win_value', 'winTarget'],
        ];

        foreach ($aliases as $target => $keys) {
            foreach ($keys as $key) {
                if (! array_key_exists($key, $input) || $input[$key] === null || $input[$key] === '') {
                    continue;
                }

                if ($target !== 'operations' && is_array($input[$key])) {
                    continue;
                }

                $values[$target] = $input[$key];
                break;
            }
        }

        return self::fromArray($values);
    }

    public static function fromArray(array $data): self
    {
        $difficulty = strtolower(trim((string) ($data['difficulty'] ?? 'balanced')));
        self::ensure(in_array($difficulty, self::DIFFICULTIES, true), 'Invalid difficulty.');

        $playerCount = self::integer($data['playerCount'] ?? 3);
        self::ensure(in_array($playerCount, self::PLAYER_COUNTS, true), 'Players must be between 2 and 5.');

        $numbersPerPlayer = self::integer($data['numbersPerPlayer'] ?? 3);
        self::ensure(in_array($numbersPerPlayer, self::NUMBER_COUNTS, true), 'Numbers per player must be between 2 and 5.');

        $timeLimit = self::integer($data['timeLimit'] ?? 30);
        self::ensure(in_array($timeLimit, self::TIME_LIMITS, true), 'Time limit must be 10, 15, 30, 45 or 60 seconds.');

        $targetLimit = self::integer($data['targetLimit'] ?? 20);
        self::ensure(in_array($targetLimit, self::TARGET_LIMITS, true), 'Target limit must be 10, 20, 50 or 100.');

        $operations = self::normalizeOperations($data['operations'] ?? ['+', '-', '*']);

        $required = strtolower(trim((string) ($data['requiredOperations'] ?? 'any')));
        self::ensure(in_array($required, self::REQUIRED_MODES, true), 'Invalid required-operations mode.');

        $winCondition = strtolower(trim((string) ($data['winCondition'] ?? 'rounds')));
        self::ensure(in_array($winCondition, ['score', 'rounds'], true), 'Win condition must be score or rounds.');

        $winValue = self::integer($data['winValue'] ?? ($winCondition === 'rounds' ? 5 : 10));
        $allowedWinValues = $winCondition === 'score' ? self::SCORE_OPTIONS : self::ROUND_OPTIONS;
        self::ensure(in_array($winValue, $allowedWinValues, true), 'Invalid winning score or round count.');

        if ($required === 'all' && $numbersPerPlayer - 1 < count($operations)) {
            throw new InvalidArgumentException('Using all selected operations needs more numbers per player.');
        }

        if ($required === 'at_least_two' && $numbersPerPlayer < 3) {
            throw new InvalidArgumentException('At least two operations needs at least 3 numbers per player.');
        }

        return new self(
            $playerCount,
            $numbersPerPlayer,
            $timeLimit,
            $targetLimit,
            $operations,
            $required,
            $difficulty,
            $winCondition,
            $winValue,
        );
    }

    public function toArray(): array
    {
        return [
            'playerCount' => $this->playerCount,
            'numbersPerPlayer' => $this->numbersPerPlayer,
            'timeLimit' => $this->timeLimit,
            'targetLimit' => $this->targetLimit,
            'operations' => $this->operations,
            'requiredOperations' => $this->requiredOperations,
            'difficulty' => $this->difficulty,
            'winCondition' => $this->winCondition,
            'winValue' => $this->winValue,
        ];
    }

    private static function normalizeOperations(mixed $operations): array
    {
        if (! is_array($operations)) {
            throw new InvalidArgumentException('Operations must be a list.');
        }

        $map = [
            '+' => '+', 'add' => '+', 'addition' => '+',
            '-' => '-', 'subtract' => '-', 'subtraction' => '-',
            '*' => '*', 'x' => '*', '×' => '*', 'multiply' => '*', 'multiplication' => '*',
            '/' => '/', '÷' => '/', 'divide' => '/', 'division' => '/',
        ];

        $normalized = [];
        foreach ($operations as $operation) {
            $key = strtolower(trim((string) $operation));
            if (isset($map[$key])) {
                $normalized[$map[$key]] = true;
            }
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('At least one operation must be selected.');
        }

        return array_values(array_filter(self::OPERATIONS, fn (string $op): bool => isset($normalized[$op])));
    }

    private static function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return -1;
    }

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new InvalidArgumentException($message);
        }
    }
}
