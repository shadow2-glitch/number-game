<?php

namespace App\Multiplayer;

use RuntimeException;

final class RoomException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(404, 'room_not_found', 'That room code was not found.');
    }

    public static function expired(): self
    {
        return new self(410, 'room_expired', 'This room has expired.');
    }

    public static function full(): self
    {
        return new self(409, 'room_full', 'This room already has 5 players.');
    }

    public static function forbidden(string $message = 'You are not allowed to perform this action.'): self
    {
        return new self(403, 'forbidden', $message);
    }

    public static function conflict(string $errorCode, string $message): self
    {
        return new self(409, $errorCode, $message);
    }
}
