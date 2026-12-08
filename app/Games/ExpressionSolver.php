<?php

namespace App\Games;

final class ExpressionSolver
{
    private const VALUE_LIMIT = 1000000;

    private const BITS = ['+' => 1, '-' => 2, '*' => 4, '/' => 8];

    /**
     * All integer values reachable using every number exactly once.
     *
     * Returns value => list of operation bitmasks that can produce it.
     *
     * @param  array<int, int>  $numbers
     * @param  array<int, string>  $operations
     * @return array<int, array<int, bool>>
     */
    public function solutions(array $numbers, array $operations): array
    {
        $bits = $this->bits($operations);
        $memo = [];
        $count = count($numbers);

        $solve = function (int $mask) use (&$solve, &$memo, $numbers, $bits): array {
            if (isset($memo[$mask])) {
                return $memo[$mask];
            }

            if ($mask === 0) {
                return [];
            }

            if (($mask & ($mask - 1)) === 0) {
                $index = 0;
                while ((1 << $index) !== $mask) {
                    $index += 1;
                }

                return $memo[$mask] = [$numbers[$index] => [0 => true]];
            }

            $result = [];

            for ($left = ($mask - 1) & $mask; $left > 0; $left = ($left - 1) & $mask) {
                $right = $mask ^ $left;
                if ($left >= $right) {
                    continue;
                }

                foreach ($solve($left) as $x => $leftMasks) {
                    foreach ($solve($right) as $y => $rightMasks) {
                        foreach ($bits as $operation => $bit) {
                            foreach ($this->combine($x, $y, $operation) as $value) {
                                if (abs($value) > self::VALUE_LIMIT) {
                                    continue;
                                }

                                foreach ($leftMasks as $leftMask => $_) {
                                    foreach ($rightMasks as $rightMask => $__) {
                                        $combined = $leftMask | $rightMask | $bit;
                                        $result[$value][$combined] = true;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            return $memo[$mask] = $result;
        };

        return $solve((1 << $count) - 1);
    }

    /**
     * @param  array<int, int>  $numbers
     */
    public function canReach(array $numbers, int $target, GameSettings $settings): bool
    {
        $solutions = $this->solutions($numbers, $settings->operations);

        if (! isset($solutions[$target])) {
            return false;
        }

        $fullMask = 0;
        foreach ($this->bits($settings->operations) as $bit) {
            $fullMask |= $bit;
        }

        foreach (array_keys($solutions[$target]) as $mask) {
            if ($this->satisfies($mask, $fullMask, $settings->requiredOperations)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $operations
     * @return array<string, int>
     */
    private function bits(array $operations): array
    {
        $bits = [];
        foreach ($operations as $operation) {
            if (isset(self::BITS[$operation])) {
                $bits[$operation] = self::BITS[$operation];
            }
        }

        return $bits;
    }

    /**
     * @return array<int, int>
     */
    private function combine(int $x, int $y, string $operation): array
    {
        return match ($operation) {
            '+' => [$x + $y],
            '-' => [$x - $y, $y - $x],
            '*' => [$x * $y],
            '/' => $this->divide($x, $y),
            default => [],
        };
    }

    /**
     * @return array<int, int>
     */
    private function divide(int $x, int $y): array
    {
        $results = [];

        if ($y !== 0 && $x % $y === 0) {
            $results[] = intdiv($x, $y);
        }

        if ($x !== 0 && $y % $x === 0) {
            $results[] = intdiv($y, $x);
        }

        return $results;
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
