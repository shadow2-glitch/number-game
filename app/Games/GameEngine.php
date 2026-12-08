<?php

namespace App\Games;

use Random\RandomException;
use RuntimeException;

final class GameEngine
{
    public function __construct(
        private readonly NumberGenerator $generator = new NumberGenerator,
        private readonly ExpressionSolver $solver = new ExpressionSolver,
        private readonly ExpressionValidator $validator = new ExpressionValidator,
    ) {}

    /**
     * Generate a target and one solvable set of private numbers per player.
     *
     * @throws RandomException
     * @throws RuntimeException
     */
    public function newRound(GameSettings $settings): Round
    {
        for ($attempt = 0; $attempt < 100; $attempt += 1) {
            $target = $this->generator->target($settings->targetLimit);
            $players = [];
            $solvable = true;

            for ($player = 1; $player <= $settings->playerCount; $player += 1) {
                $numbers = null;

                for ($try = 0; $try < 80; $try += 1) {
                    $candidate = $this->generator->numbers($settings->numbersPerPlayer, $settings->difficulty);

                    if ($this->solver->canReach($candidate, $target, $settings)) {
                        $numbers = $candidate;
                        break;
                    }
                }

                if ($numbers === null) {
                    $solvable = false;
                    break;
                }

                $players[] = ['id' => $player, 'numbers' => $numbers];
            }

            if ($solvable) {
                return new Round($target, $players, $settings);
            }
        }

        throw new RuntimeException('A solvable round could not be generated with these settings.');
    }

    /**
     * @param  array<int, int>  $playerNumbers
     */
    public function validate(string $expression, array $playerNumbers, ?int $target, GameSettings $settings): ValidationResult
    {
        return $this->validator->validate($expression, $playerNumbers, $target, $settings);
    }
}
