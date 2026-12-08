<?php

namespace App\Http\Controllers;

use App\Accounts\AccountException;
use App\Accounts\AccountService;
use App\Models\Account;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Random\RandomException;

final class AccountController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function claim(Request $request): JsonResponse
    {
        try {
            $claimed = $this->accounts->claim((string) $request->input('username', ''));
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RandomException) {
            return $this->error(500, 'generation_failed', 'Your username could not be created.');
        }

        return response()->json([
            'valid' => true,
            'username' => $claimed['account']->username,
            'token' => $claimed['token'],
            'account' => $this->accountPayload($claimed['account']),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }

        return response()->json([
            'valid' => true,
            'username' => $account->username,
            'account' => $this->accountPayload($account),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        try {
            $this->accounts->requireAccount($this->token($request));
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }

        return response()->json([
            'valid' => true,
            'results' => $this->accounts->search((string) $request->query('q', '')),
        ]);
    }

    public function leaderboard(Request $request): JsonResponse
    {
        return response()->json([
            'valid' => true,
            'results' => $this->accounts->leaderboard((int) $request->query('limit', 10)),
        ]);
    }

    private function token(Request $request): string
    {
        return (string) $request->header('X-Account-Token', '');
    }

    /**
     * @return array<string, mixed>
     */
    private function accountPayload(Account $account): array
    {
        return [
            'username' => $account->username,
            'score' => (int) $account->computer_score + (int) $account->multiplayer_score,
            'computerScore' => (int) $account->computer_score,
            'multiplayerScore' => (int) $account->multiplayer_score,
            'gamesPlayed' => (int) $account->computer_games_played + (int) $account->multiplayer_games_played,
            'computerGamesPlayed' => (int) $account->computer_games_played,
            'multiplayerGamesPlayed' => (int) $account->multiplayer_games_played,
            'wins' => (int) $account->computer_wins + (int) $account->multiplayer_wins,
        ];
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json([
            'valid' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
