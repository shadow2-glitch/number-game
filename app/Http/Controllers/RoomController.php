<?php

namespace App\Http\Controllers;

use App\Accounts\AccountService;
use App\Games\GameSettings;
use App\Models\Account;
use App\Multiplayer\RoomException;
use App\Multiplayer\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Random\RandomException;

final class RoomController extends Controller
{
    public function __construct(
        private readonly RoomService $rooms,
        private readonly AccountService $accounts,
    ) {}

    public function create(Request $request): JsonResponse
    {
        try {
            $settings = GameSettings::fromHostInput($this->settingsInput($request));
            $name = (string) ($request->input('name') ?? $request->input('host') ?? '');
            $created = $this->rooms->createRoom($name, $settings, $this->account($request), (string) $request->input('avatar', 'blue'));
        } catch (InvalidArgumentException $exception) {
            return $this->error(422, 'invalid_settings', $exception->getMessage());
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RandomException) {
            return $this->error(500, 'generation_failed', 'A room could not be created.');
        }

        return response()->json([
            'code' => $created['room']->code,
            'token' => $created['token'],
            'isHost' => true,
            'name' => $created['name'],
            'state' => $this->rooms->state($created['room']->code, $created['token']),
        ], 201);
    }

    public function join(Request $request, string $code): JsonResponse
    {
        try {
            $name = (string) ($request->input('name') ?? $request->input('player') ?? '');
            $token = (string) ($request->input('token') ?? $this->token($request));
            $joined = $this->rooms->joinRoom($code, $name, $token, $this->account($request), (string) $request->input('avatar', 'blue'));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (RandomException) {
            return $this->error(500, 'generation_failed', 'A player token could not be created.');
        }

        return response()->json([
            'code' => $joined['room']->code,
            'token' => $joined['token'],
            'isHost' => $joined['isHost'],
            'name' => $joined['player']->name,
            'state' => $this->rooms->state($joined['room']->code, $joined['token']),
        ]);
    }

    public function state(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->state($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function start(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->start($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function submit(Request $request, string $code): JsonResponse
    {
        try {
            $expression = (string) $request->input('expression', '');

            return response()->json($this->rooms->submit($code, $this->token($request), $expression));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function leave(Request $request, string $code): JsonResponse
    {
        try {
            $this->rooms->leave($code, $this->token($request));

            return response()->json(['left' => true]);
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function updateSettings(Request $request, string $code): JsonResponse
    {
        try {
            $input = $request->input('settings', []);
            $settings = $this->rooms->updateSettings(
                $code,
                $this->token($request),
                is_array($input) ? $input : $request->all(),
            );

            return response()->json($settings);
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->error(422, 'invalid_settings', $exception->getMessage());
        }
    }

    public function cancel(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->cancelRound($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function end(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->endGame($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function reset(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->resetRoom($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function history(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->history($code, $this->token($request)));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function ready(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->setReady(
                $code,
                $this->token($request),
                (bool) $request->input('ready', true),
            ));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function mic(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->setMic(
                $code,
                $this->token($request),
                (bool) $request->input('enabled', false),
            ));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function sendSignal(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json($this->rooms->sendSignal(
                $code,
                $this->token($request),
                (int) $request->input('toPlayerId', 0),
                (string) $request->input('type', ''),
                $request->input('payload'),
            ));
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    public function signals(Request $request, string $code): JsonResponse
    {
        try {
            return response()->json([
                'signals' => $this->rooms->signals(
                    $code,
                    $this->token($request),
                    (int) $request->query('after', 0),
                ),
            ]);
        } catch (RoomException $exception) {
            return $this->error($exception->status, $exception->errorCode, $exception->getMessage());
        }
    }

    private function account(Request $request): ?Account
    {
        return $this->accounts->accountForToken((string) $request->header('X-Account-Token', ''));
    }

    private function settingsInput(Request $request): array
    {
        $nested = $request->input('settings', []);

        return is_array($nested) && $nested !== [] ? $nested : $request->all();
    }

    private function token(Request $request): string
    {
        return (string) $request->header('X-Player-Token', '');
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
