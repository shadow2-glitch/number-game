<?php

namespace App\Accounts;

use RuntimeException;

final class AccountException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'unauthorized', 'Claim a username first, then sign in on this device.');
    }

    public static function usernameTaken(): self
    {
        return new self(409, 'username_taken', 'That username is already taken.');
    }

    public static function invalidUsername(): self
    {
        return new self(422, 'invalid_username', 'Use 3–20 letters, numbers or underscores.');
    }
}
