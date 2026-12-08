<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GameApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_round_endpoint_returns_a_generated_round(): void
    {
        $response = $this->postJson('/api/game/round', [
            'difficulty' => 'balanced',
            'players' => 2,
            'numbers' => 3,
            'target_limit' => 10,
        ]);

        $response->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('round.settings.playerCount', 2)
            ->assertJsonPath('round.settings.numbersPerPlayer', 3)
            ->assertJsonPath('round.settings.targetLimit', 10)
            ->assertJsonCount(2, 'round.players');

        $target = $response->json('round.target');
        $this->assertGreaterThanOrEqual(1, $target);
        $this->assertLessThanOrEqual(10, $target);
    }

    public function test_validate_endpoint_accepts_a_correct_expression(): void
    {
        $response = $this->postJson('/api/game/validate', [
            'settings' => [
                'operations' => ['+', '-', '*', '/'],
                'required_operations' => 'any',
                'numbers' => 3,
            ],
            'numbers' => [2, 3, 4],
            'target' => 20,
            'expression' => '(2 + 3) * 4',
        ]);

        $response->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('value', 20);
    }

    public function test_validate_endpoint_rejects_division_by_zero(): void
    {
        $response = $this->postJson('/api/game/validate', [
            'settings' => [
                'operations' => ['+', '/'],
                'required_operations' => 'any',
                'numbers' => 3,
            ],
            'numbers' => [5, 0, 1],
            'target' => 6,
            'expression' => '5 / 0 + 1',
        ]);

        $response->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('errors.0.code', 'division_by_zero');
    }

    public function test_round_endpoint_rejects_invalid_settings(): void
    {
        $this->postJson('/api/game/round', ['players' => 1])
            ->assertStatus(422)
            ->assertJsonPath('valid', false);
    }
}
