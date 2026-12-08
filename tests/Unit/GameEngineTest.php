<?php

namespace Tests\Unit;

use App\Games\ExpressionSolver;
use App\Games\GameEngine;
use App\Games\GameSettings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GameEngineTest extends TestCase
{
    private GameEngine $engine;

    private ExpressionSolver $solver;

    protected function setUp(): void
    {
        $this->engine = new GameEngine;
        $this->solver = new ExpressionSolver;
    }

    public function test_generates_solvable_rounds_for_every_difficulty(): void
    {
        foreach (GameSettings::DIFFICULTIES as $difficulty) {
            $settings = GameSettings::forDifficulty($difficulty);

            for ($roundNumber = 0; $roundNumber < 5; $roundNumber += 1) {
                $round = $this->engine->newRound($settings);

                $this->assertCount($settings->playerCount, $round->players);
                $this->assertGreaterThanOrEqual(1, $round->target);
                $this->assertLessThanOrEqual($settings->targetLimit, $round->target);

                foreach ($round->players as $player) {
                    $this->assertCount($settings->numbersPerPlayer, $player['numbers']);
                    $this->assertTrue(
                        $this->solver->canReach($player['numbers'], $round->target, $settings),
                        "Difficulty {$difficulty} produced an unsolvable player set."
                    );
                }
            }
        }
    }

    public function test_host_settings_override_the_difficulty_preset(): void
    {
        $settings = GameSettings::fromHostInput([
            'difficulty' => 'easy',
            'players' => 4,
            'numbers' => 5,
            'time_limit' => 10,
            'target_limit' => 100,
            'operations' => ['+', '×', '÷'],
            'required_operations' => 'at_least_two',
            'win_condition' => 'score',
            'win_value' => 15,
        ]);

        $this->assertSame(4, $settings->playerCount);
        $this->assertSame(5, $settings->numbersPerPlayer);
        $this->assertSame(10, $settings->timeLimit);
        $this->assertSame(100, $settings->targetLimit);
        $this->assertSame(['+', '*', '/'], $settings->operations);
        $this->assertSame('at_least_two', $settings->requiredOperations);
        $this->assertSame('score', $settings->winCondition);
        $this->assertSame(15, $settings->winValue);
        $this->assertSame('easy', $settings->difficulty);

        $round = $this->engine->newRound($settings);
        $this->assertCount(4, $round->players);
        $this->assertLessThanOrEqual(100, $round->target);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $invalid = [
            ['playerCount' => 1],
            ['numbersPerPlayer' => 6],
            ['timeLimit' => 20],
            ['targetLimit' => 30],
            ['operations' => []],
            ['winCondition' => 'score', 'winValue' => 999],
            ['numbersPerPlayer' => 2, 'operations' => ['+', '-', '*'], 'requiredOperations' => 'all'],
            ['numbersPerPlayer' => 2, 'requiredOperations' => 'at_least_two'],
        ];

        foreach ($invalid as $override) {
            try {
                GameSettings::fromArray(array_merge([
                    'playerCount' => 2,
                    'numbersPerPlayer' => 3,
                    'timeLimit' => 30,
                    'targetLimit' => 20,
                    'operations' => ['+', '-', '*'],
                    'requiredOperations' => 'any',
                    'difficulty' => 'balanced',
                    'winCondition' => 'rounds',
                    'winValue' => 5,
                ], $override));
                $this->fail('Invalid settings were accepted: '.json_encode($override));
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_presets_match_the_difficulty_levels(): void
    {
        $easy = GameSettings::forDifficulty('easy');
        $this->assertSame(2, $easy->playerCount);
        $this->assertSame(2, $easy->numbersPerPlayer);
        $this->assertSame(10, $easy->targetLimit);
        $this->assertSame(['+', '-'], $easy->operations);
        $this->assertSame('any', $easy->requiredOperations);

        $challenging = GameSettings::forDifficulty('challenging');
        $this->assertSame(5, $challenging->playerCount);
        $this->assertSame(5, $challenging->numbersPerPlayer);
        $this->assertSame(100, $challenging->targetLimit);
        $this->assertSame(['+', '-', '*', '/'], $challenging->operations);
        $this->assertSame('all', $challenging->requiredOperations);
    }

    public function test_random_difficulty_produces_valid_settings(): void
    {
        for ($i = 0; $i < 20; $i += 1) {
            $settings = GameSettings::forDifficulty('random');
            $this->assertContains($settings->difficulty, GameSettings::DIFFICULTIES);
            $this->assertContains($settings->numbersPerPlayer, GameSettings::NUMBER_COUNTS);
            $this->assertNotEmpty($settings->operations);
        }
    }

    public function test_addition_only_settings_still_produce_solvable_rounds(): void
    {
        $settings = GameSettings::fromArray([
            'playerCount' => 2,
            'numbersPerPlayer' => 4,
            'timeLimit' => 30,
            'targetLimit' => 20,
            'operations' => ['+'],
            'requiredOperations' => 'any',
            'difficulty' => 'easy',
            'winCondition' => 'rounds',
            'winValue' => 5,
        ]);

        for ($i = 0; $i < 5; $i += 1) {
            $round = $this->engine->newRound($settings);
            $this->assertTrue($this->solver->canReach($round->players[0]['numbers'], $round->target, $settings));
        }
    }

    public function test_all_operations_required_settings_produce_solvable_rounds(): void
    {
        $settings = GameSettings::fromArray([
            'playerCount' => 2,
            'numbersPerPlayer' => 5,
            'timeLimit' => 15,
            'targetLimit' => 50,
            'operations' => ['+', '-', '*', '/'],
            'requiredOperations' => 'all',
            'difficulty' => 'challenging',
            'winCondition' => 'score',
            'winValue' => 10,
        ]);

        for ($i = 0; $i < 5; $i += 1) {
            $round = $this->engine->newRound($settings);
            $this->assertTrue($this->solver->canReach($round->players[0]['numbers'], $round->target, $settings));
        }
    }

    public function test_engine_validates_expressions_against_settings(): void
    {
        $settings = GameSettings::forDifficulty('balanced');

        $valid = $this->engine->validate('(2 + 3) * 4', [2, 3, 4], 20, $settings);
        $invalid = $this->engine->validate('2 + 3 + 4', [2, 3, 4], 20, $settings);

        $this->assertTrue($valid->valid);
        $this->assertFalse($invalid->valid);
    }
}
