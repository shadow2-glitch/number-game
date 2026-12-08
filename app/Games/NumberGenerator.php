<?php

namespace App\Games;

use Random\RandomException;

final class NumberGenerator
{
    private const MAX_BY_DIFFICULTY = [
        'easy' => 9,
        'balanced' => 12,
        'challenging' => 20,
    ];

    /**
     * @throws RandomException
     */
    public function target(int $limit): int
    {
        return random_int(1, $limit);
    }

    /**
     * @return array<int, int>
     *
     * @throws RandomException
     */
    public function numbers(int $count, string $difficulty): array
    {
        $max = $this->maxValue($difficulty);
        $numbers = [];

        for ($i = 0; $i < $count; $i += 1) {
            $numbers[] = random_int(1, $max);
        }

        return $numbers;
    }

    /**
     * @throws RandomException
     */
    private function maxValue(string $difficulty): int
    {
        if ($difficulty === 'random') {
            $keys = array_keys(self::MAX_BY_DIFFICULTY);

            return self::MAX_BY_DIFFICULTY[$keys[random_int(0, count($keys) - 1)]];
        }

        return self::MAX_BY_DIFFICULTY[$difficulty] ?? 12;
    }
}
