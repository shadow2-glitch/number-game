<?php

namespace App\Games;

final class ExpressionValidator
{
    private const VALUE_LIMIT = 1000000;

    private const OPERATION_TOKENS = [
        '+' => '+', '-' => '-', '−' => '-', '*' => '*', '/' => '/', '×' => '*', '÷' => '/',
    ];

    /** @var array<int, array<string, mixed>> */
    private array $tokens = [];

    private int $position = 0;

    /** @var array<int, int> */
    private array $numbersUsed = [];

    /** @var array<string, bool> */
    private array $operationsUsed = [];

    /** @var array<int, array<string, string>> */
    private array $errors = [];

    /**
     * @param  array<int, int>  $playerNumbers
     */
    public function validate(string $expression, array $playerNumbers, ?int $target, GameSettings $settings): ValidationResult
    {
        $this->reset();
        $tokens = $this->tokenize($expression);

        if ($tokens === null) {
            return ValidationResult::failure([$this->error('syntax', 'The expression contains unsupported characters.')]);
        }

        $this->tokens = $tokens;
        $value = $this->parseExpression();

        if ($value !== null && $this->position < count($this->tokens)) {
            $value = null;
            $this->addError('syntax', 'Unexpected characters at the end of the expression.');
        }

        $numbersUsed = $this->numbersUsed;
        $operationsUsed = array_keys($this->operationsUsed);

        if ($value === null) {
            return ValidationResult::failure($this->errors, $numbersUsed, $operationsUsed);
        }

        $this->checkNumbers($playerNumbers);
        $this->checkOperations($settings);

        if ($target !== null && $value !== $target) {
            $this->addError('wrong_target', "The expression evaluates to {$value}, not {$target}.");
        }

        if ($this->errors !== []) {
            return ValidationResult::failure($this->errors, $numbersUsed, $operationsUsed, $value);
        }

        return ValidationResult::success($value, $numbersUsed, $operationsUsed);
    }

    private function reset(): void
    {
        $this->tokens = [];
        $this->position = 0;
        $this->numbersUsed = [];
        $this->operationsUsed = [];
        $this->errors = [];
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function tokenize(string $expression): ?array
    {
        $tokens = [];
        $length = mb_strlen($expression);

        for ($i = 0; $i < $length; $i += 1) {
            $character = mb_substr($expression, $i, 1);

            if ($character === ' ' || $character === "\t" || $character === "\n" || $character === "\r") {
                continue;
            }

            if (ctype_digit($character)) {
                $digits = $character;
                while ($i + 1 < $length && ctype_digit(mb_substr($expression, $i + 1, 1))) {
                    $digits .= mb_substr($expression, $i + 1, 1);
                    $i += 1;
                }

                if (strlen($digits) > 6) {
                    return null;
                }

                $tokens[] = ['type' => 'number', 'value' => (int) $digits];

                continue;
            }

            if (isset(self::OPERATION_TOKENS[$character])) {
                $tokens[] = ['type' => 'operation', 'value' => self::OPERATION_TOKENS[$character]];

                continue;
            }

            if ($character === '(' || $character === ')') {
                $tokens[] = ['type' => 'parenthesis', 'value' => $character];

                continue;
            }

            return null;
        }

        return $tokens;
    }

    private function parseExpression(): ?int
    {
        $value = $this->parseTerm();

        if ($value === null) {
            return null;
        }

        while ($this->isOperation(['+', '-'])) {
            $operation = $this->tokens[$this->position]['value'];
            $this->position += 1;

            $right = $this->parseTerm();
            if ($right === null) {
                return null;
            }

            $value = $operation === '+' ? $value + $right : $value - $right;
            $this->operationsUsed[$operation] = true;

            if (! $this->withinLimit($value)) {
                return null;
            }
        }

        return $value;
    }

    private function parseTerm(): ?int
    {
        $value = $this->parseFactor();

        if ($value === null) {
            return null;
        }

        while ($this->isOperation(['*', '/'])) {
            $operation = $this->tokens[$this->position]['value'];
            $this->position += 1;

            $right = $this->parseFactor();
            if ($right === null) {
                return null;
            }

            if ($operation === '/') {
                if ($right === 0) {
                    $this->addError('division_by_zero', 'Division by zero is not allowed.');

                    return null;
                }

                if ($value % $right !== 0) {
                    $this->addError('non_integer_division', 'Only exact integer division is allowed.');

                    return null;
                }

                $value = intdiv($value, $right);
            } else {
                $value *= $right;
            }

            $this->operationsUsed[$operation] = true;

            if (! $this->withinLimit($value)) {
                return null;
            }
        }

        return $value;
    }

    private function parseFactor(): ?int
    {
        $token = $this->tokens[$this->position] ?? null;

        if ($token === null) {
            $this->addError('syntax', 'The expression is incomplete.');

            return null;
        }

        if ($token['type'] === 'number') {
            $this->position += 1;
            $this->numbersUsed[] = $token['value'];

            return $token['value'];
        }

        if ($token['type'] === 'parenthesis' && $token['value'] === '(') {
            $this->position += 1;
            $value = $this->parseExpression();

            if ($value === null) {
                return null;
            }

            $closing = $this->tokens[$this->position] ?? null;
            if ($closing === null || $closing['type'] !== 'parenthesis' || $closing['value'] !== ')') {
                $this->addError('syntax', 'A closing parenthesis is missing.');

                return null;
            }

            $this->position += 1;

            return $value;
        }

        $this->addError('syntax', 'Unexpected symbol in the expression.');

        return null;
    }

    /**
     * @param  array<int, string>  $operations
     */
    private function isOperation(array $operations): bool
    {
        $token = $this->tokens[$this->position] ?? null;

        return $token !== null
            && $token['type'] === 'operation'
            && in_array($token['value'], $operations, true);
    }

    /**
     * @param  array<int, int>  $playerNumbers
     */
    private function checkNumbers(array $playerNumbers): void
    {
        $used = $this->numbersUsed;
        $expected = $playerNumbers;
        sort($used);
        sort($expected);

        if ($used === $expected) {
            return;
        }

        $counts = array_count_values($expected);
        $unauthorized = [];

        foreach ($used as $number) {
            if (! isset($counts[$number])) {
                $unauthorized[] = $number;
            }
        }

        if ($unauthorized !== []) {
            $values = implode(', ', $unauthorized);
            $this->addError('unauthorized_numbers', "Numbers not available to this player: {$values}.");

            return;
        }

        foreach ($used as $number) {
            $counts[$number] -= 1;
        }

        $this->addError('numbers_mismatch', 'Every available number must be used exactly once.');
    }

    private function checkOperations(GameSettings $settings): void
    {
        $used = array_keys($this->operationsUsed);

        foreach ($used as $operation) {
            if (! in_array($operation, $settings->operations, true)) {
                $this->addError('operation_not_allowed', "Operation {$operation} is not selected for this game.");
            }
        }

        if ($settings->requiredOperations === 'all' && count($used) !== count($settings->operations)) {
            $this->addError('required_operations_not_met', 'All selected operations must be used.');
        }

        if ($settings->requiredOperations === 'at_least_two' && count($used) < 2) {
            $this->addError('required_operations_not_met', 'At least two different operations must be used.');
        }
    }

    private function withinLimit(int $value): bool
    {
        if (abs($value) <= self::VALUE_LIMIT) {
            return true;
        }

        $this->addError('overflow', 'The intermediate result is too large.');

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function error(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }

    private function addError(string $code, string $message): void
    {
        $this->errors[] = $this->error($code, $message);
    }
}
