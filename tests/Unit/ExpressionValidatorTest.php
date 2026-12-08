<?php

namespace Tests\Unit;

use App\Games\ExpressionValidator;
use App\Games\GameSettings;
use PHPUnit\Framework\TestCase;

final class ExpressionValidatorTest extends TestCase
{
    private function settings(array $overrides = []): GameSettings
    {
        return GameSettings::fromArray(array_merge([
            'playerCount' => 2,
            'numbersPerPlayer' => 3,
            'timeLimit' => 30,
            'targetLimit' => 20,
            'operations' => ['+', '-', '*', '/'],
            'requiredOperations' => 'any',
            'difficulty' => 'balanced',
            'winCondition' => 'rounds',
            'winValue' => 5,
        ], $overrides));
    }

    public function test_accepts_a_valid_expression_using_parentheses(): void
    {
        $result = (new ExpressionValidator)->validate('(2 + 3) * 4', [2, 3, 4], 20, $this->settings());

        $this->assertTrue($result->valid);
        $this->assertSame(20, $result->value);
        $this->assertSame([2, 3, 4], $result->numbersUsed);
        $this->assertContains('+', $result->operationsUsed);
        $this->assertContains('*', $result->operationsUsed);
    }

    public function test_accepts_exact_division_and_unicode_operators(): void
    {
        $result = (new ExpressionValidator)->validate('8 ÷ 2 × 1', [8, 2, 1], 4, $this->settings());

        $this->assertTrue($result->valid);
        $this->assertSame(4, $result->value);
        $this->assertContains('/', $result->operationsUsed);
        $this->assertContains('*', $result->operationsUsed);
    }

    public function test_accepts_unicode_minus_from_the_operation_pad(): void
    {
        $result = (new ExpressionValidator)->validate('8 − 2 × 1', [8, 2, 1], 6, $this->settings());

        $this->assertTrue($result->valid);
        $this->assertContains('-', $result->operationsUsed);
        $this->assertContains('*', $result->operationsUsed);
    }

    public function test_rejects_invalid_syntax(): void
    {
        $result = (new ExpressionValidator)->validate('2 + * 3', [2, 3, 4], 5, $this->settings());

        $this->assertFalse($result->valid);
        $this->assertSame('syntax', $result->errors[0]['code']);
    }

    public function test_rejects_division_by_zero(): void
    {
        $result = (new ExpressionValidator)->validate('5 / 0 + 1', [5, 0, 1], 6, $this->settings());

        $this->assertFalse($result->valid);
        $this->assertSame('division_by_zero', $result->errors[0]['code']);
    }

    public function test_rejects_non_integer_division(): void
    {
        $result = (new ExpressionValidator)->validate('5 / 2 + 1', [5, 2, 1], 3, $this->settings());

        $this->assertFalse($result->valid);
        $this->assertSame('non_integer_division', $result->errors[0]['code']);
    }

    public function test_rejects_unauthorized_numbers(): void
    {
        $result = (new ExpressionValidator)->validate('2 + 5 + 4', [2, 3, 4], 11, $this->settings());

        $this->assertFalse($result->valid);
        $this->assertSame('unauthorized_numbers', $result->errors[0]['code']);
    }

    public function test_rejects_reused_and_missing_numbers(): void
    {
        $settings = $this->settings(['numbersPerPlayer' => 2]);
        $result = (new ExpressionValidator)->validate('2 + 2', [2, 3], 4, $settings);

        $this->assertFalse($result->valid);
        $this->assertSame('numbers_mismatch', $result->errors[0]['code']);
    }

    public function test_rejects_a_wrong_target(): void
    {
        $result = (new ExpressionValidator)->validate('1 + 2 + 3', [1, 2, 3], 7, $this->settings());

        $this->assertFalse($result->valid);
        $this->assertSame('wrong_target', $result->errors[0]['code']);
    }

    public function test_rejects_an_operation_that_was_not_selected(): void
    {
        $settings = $this->settings(['operations' => ['+', '-']]);
        $result = (new ExpressionValidator)->validate('2 * 3 + 1', [2, 3, 1], 7, $settings);

        $this->assertFalse($result->valid);
        $this->assertSame('operation_not_allowed', $result->errors[0]['code']);
    }

    public function test_all_selected_operations_are_required_when_configured(): void
    {
        $settings = $this->settings([
            'operations' => ['+', '*'],
            'requiredOperations' => 'all',
        ]);

        $valid = (new ExpressionValidator)->validate('(2 + 3) * 4', [2, 3, 4], 20, $settings);
        $invalid = (new ExpressionValidator)->validate('2 + 3 + 4', [2, 3, 4], 9, $settings);

        $this->assertTrue($valid->valid);
        $this->assertFalse($invalid->valid);
        $this->assertSame('required_operations_not_met', $invalid->errors[0]['code']);
    }

    public function test_at_least_two_operations_are_required_when_configured(): void
    {
        $settings = $this->settings([
            'operations' => ['+', '-', '*'],
            'requiredOperations' => 'at_least_two',
        ]);

        $valid = (new ExpressionValidator)->validate('(2 + 3) * 4', [2, 3, 4], 20, $settings);
        $invalid = (new ExpressionValidator)->validate('2 + 3 + 4', [2, 3, 4], 9, $settings);

        $this->assertTrue($valid->valid);
        $this->assertFalse($invalid->valid);
        $this->assertSame('required_operations_not_met', $invalid->errors[0]['code']);
    }
}
