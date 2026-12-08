<?php

namespace App\Http\Controllers;

use App\Accounts\AccountException;
use App\Accounts\AccountService;
use App\Games\ComputerGameService;
use App\Multiplayer\RoomException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Random\RandomException;
use Throwable;

final class ComputerGameController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly ComputerGameService $games,
    ) {}

    public function create(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));
            $input = $request->input('settings', []);
            $input = is_array($input) && $input !== [] ? $input : $request->all();
            unset($input['settings']);

            foreach ($request->all() as $key => $value) {
                if ($key !== 'settings' && ! array_key_exists($key, $input)) {
                    $input[$key] = $value;
                }
            }

            $game = $this->games->create($account, $input);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->error(422, 'invalid_settings', $exception->getMessage());
        } catch (RandomException|Throwable) {
            return $this->error(500, 'generation_failed', 'A computer game could not be generated.');
        }

        return response()->json([
            'valid' => true,
            'game' => $this->games->get($game->account, $game->id),
        ], 201);
    }

    public function createMatch(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));
            $input = $request->input('settings', []);
            $input = is_array($input) && $input !== [] ? $input : $request->all();
            unset($input['settings']);

            foreach ($request->all() as $key => $value) {
                if ($key !== 'settings' && ! array_key_exists($key, $input)) {
                    $input[$key] = $value;
                }
            }

            $match = $this->games->createMatch($account, $input);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->error(422, 'invalid_settings', $exception->getMessage());
        } catch (RandomException|Throwable) {
            return $this->error(500, 'generation_failed', 'A computer match could not be generated.');
        }

        return response()->json([
            'valid' => true,
            'match' => $this->games->getMatch($match->account, $match->id),
        ], 201);
    }

    public function showMatch(Request $request, int $id): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));

            return response()->json([
                'valid' => true,
                'match' => $this->games->getMatch($account, $id),
            ]);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function continueMatch(Request $request, int $id): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));

            return response()->json([
                'valid' => true,
                'match' => $this->games->continueMatch($account, $id),
            ]);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (Throwable) {
            return $this->error(500, 'generation_failed', 'The next round could not be generated.');
        }
    }

    public function quitMatch(Request $request, int $id): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));

            return response()->json([
                'valid' => true,
                'match' => $this->games->quitMatch($account, $id),
            ]);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));

            return response()->json([
                'valid' => true,
                'game' => $this->games->get($account, $id),
            ]);
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        try {
            $account = $this->accounts->requireAccount($this->token($request));
            $result = $this->games->submit(
                $account,
                $id,
                (string) $request->input('expression', '')
            );
        } catch (AccountException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }

        // Validation failures use the engine result shape; locked/finished
        // submissions return the full game payload.
        if (isset($result['locked']) && $result['locked'] === false && ! isset($result['id'])) {
            return response()->json($result);
        }

        return response()->json($result);
    }

    private function token(Request $request): string
    {
        return (string) $request->header('X-Account-Token', '');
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
