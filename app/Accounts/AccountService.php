<?php

namespace App\Accounts;

use App\Models\Account;
use App\Models\Room;
use Random\RandomException;

final class AccountService
{
    /**
     * @return array{account: Account, token: string}
     *
     * @throws RandomException
     */
    public function claim(string $username): array
    {
        $username = trim($username);

        if (preg_match('/^[A-Za-z0-9_]{3,20}$/', $username) !== 1) {
            throw AccountException::invalidUsername();
        }

        $normalized = mb_strtolower($username);

        if (Account::where('username_normalized', $normalized)->exists()) {
            throw AccountException::usernameTaken();
        }

        $token = bin2hex(random_bytes(32));

        $account = Account::create([
            'username' => $username,
            'username_normalized' => $normalized,
            'token_hash' => $this->hashToken($token),
            'last_seen_at' => now(),
        ]);

        return ['account' => $account, 'token' => $token];
    }

    public function accountForToken(?string $token): ?Account
    {
        if ($token === null || trim($token) === '') {
            return null;
        }

        $account = Account::where('token_hash', $this->hashToken(trim($token)))->first();

        if ($account === null) {
            return null;
        }

        if ($account->last_seen_at === null
            || $account->last_seen_at->lessThan(now()->subSeconds(60))) {
            $account->update(['last_seen_at' => now()]);
        }

        return $account;
    }

    public function requireAccount(?string $token): Account
    {
        $account = $this->accountForToken($token);

        if ($account === null) {
            throw AccountException::unauthorized();
        }

        return $account;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 5): array
    {
        $needle = mb_strtolower(trim($query));

        if (mb_strlen($needle) < 2) {
            return [];
        }

        $limit = max(1, min($limit, 10));

        $accounts = Account::query()
            ->where('username_normalized', 'like', '%'.$needle.'%')
            ->orderByRaw('(computer_score + multiplayer_score) DESC')
            ->orderBy('username')
            ->limit($limit)
            ->get();

        return $accounts->map(function (Account $account): array {
            $player = $account->roomPlayers()
                ->whereNull('left_at')
                ->where('last_seen_at', '>=', now()->subSeconds(30))
                ->whereHas('room', function ($roomQuery): void {
                    $roomQuery->whereIn('status', [Room::STATUS_WAITING, Room::STATUS_PLAYING]);
                })
                ->with('room')
                ->orderByDesc('last_seen_at')
                ->first();

            $room = $player?->room;

            return [
                'username' => $account->username,
                'online' => $player !== null,
                'roomCode' => $room !== null && $room->status === Room::STATUS_WAITING ? $room->code : null,
                'roomStatus' => $room?->status,
                'score' => (int) $account->computer_score + (int) $account->multiplayer_score,
                'computerScore' => (int) $account->computer_score,
                'multiplayerScore' => (int) $account->multiplayer_score,
            ];
        })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function leaderboard(int $limit = 10): array
    {
        $limit = max(1, min($limit, 50));

        return Account::query()
            ->orderByRaw('(computer_score + multiplayer_score) DESC')
            ->orderByRaw('(computer_wins + multiplayer_wins) DESC')
            ->orderBy('username')
            ->limit($limit)
            ->get()
            ->map(fn (Account $account, int $index): array => [
                'rank' => $index + 1,
                'username' => $account->username,
                'score' => (int) $account->computer_score + (int) $account->multiplayer_score,
                'computerScore' => (int) $account->computer_score,
                'multiplayerScore' => (int) $account->multiplayer_score,
                'gamesPlayed' => (int) $account->computer_games_played + (int) $account->multiplayer_games_played,
                'wins' => (int) $account->computer_wins + (int) $account->multiplayer_wins,
            ])
            ->all();
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
