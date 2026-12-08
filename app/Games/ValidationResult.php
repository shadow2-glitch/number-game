<?php

namespace App\Games;

final class ValidationResult
{
    /**
     * @param  array<int, int>  $numbersUsed
     * @param  array<int, string>  $operationsUsed
     * @param  array<int, array<string, string>>  $errors
     */
    public function __construct(
        public readonly bool $valid,
        public readonly ?int $value,
        public readonly array $numbersUsed,
        public readonly array $operationsUsed,
        public readonly array $errors,
    ) {}

    /**
     * @param  array<int, int>  $numbersUsed
     * @param  array<int, string>  $operationsUsed
     */
    public static function success(int $value, array $numbersUsed, array $operationsUsed): self
    {
        return new self(true, $value, $numbersUsed, $operationsUsed, []);
    }

    /**
     * @param  array<int, array<string, string>>  $errors
     * @param  array<int, int>  $numbersUsed
     * @param  array<int, string>  $operationsUsed
     */
    public static function failure(array $errors, array $numbersUsed = [], array $operationsUsed = [], ?int $value = null): self
    {
        return new self(false, $value, $numbersUsed, $operationsUsed, $errors);
    }

    public function toArray(): array
    {
        return [
            'valid' => $this->valid,
            'value' => $this->value,
            'numbersUsed' => $this->numbersUsed,
            'operationsUsed' => $this->operationsUsed,
            'errors' => $this->errors,
        ];
    }
}
