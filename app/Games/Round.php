<?php

namespace App\Games;

final class Round
{
    /**
     * @param  array<int, array<string, mixed>>  $players
     */
    public function __construct(
        public readonly int $target,
        public readonly array $players,
        public readonly GameSettings $settings,
    ) {}

    public function toArray(): array
    {
        return [
            'target' => $this->target,
            'players' => $this->players,
            'settings' => $this->settings->toArray(),
        ];
    }
}
