<?php

namespace App\Http\Controllers;

use App\Games\GameEngine;
use App\Games\GameSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Random\RandomException;
use RuntimeException;

final class GameApiController extends Controller
{
    public function round(Request $request, GameEngine $engine): JsonResponse
    {
        try {
            $settings = GameSettings::fromHostInput($this->settingsInput($request));
            $round = $engine->newRound($settings);
        } catch (InvalidArgumentException $exception) {
            return $this->error([$exception->getMessage()], 422);
        } catch (RandomException|RuntimeException $exception) {
            return $this->error(['A round could not be generated with these settings.'], 500);
        }

        return response()->json([
            'valid' => true,
            'round' => $round->toArray(),
        ]);
    }

    public function validate(Request $request, GameEngine $engine): JsonResponse
    {
        try {
            $settings = GameSettings::fromHostInput($this->settingsInput($request));
        } catch (InvalidArgumentException $exception) {
            return $this->error([$exception->getMessage()], 422);
        }

        $numbers = $request->input('numbers', []);

        if (! is_array($numbers) || count($numbers) !== $settings->numbersPerPlayer) {
            return $this->error(['Provide exactly the player\'s available numbers.'], 422);
        }

        $numbers = array_values(array_map('intval', $numbers));
        $target = (int) $request->input('target', 0);
        $expression = (string) $request->input('expression', '');

        $result = $engine->validate($expression, $numbers, $target, $settings);

        return response()->json($result->toArray());
    }

    private function settingsInput(Request $request): array
    {
        $nested = $request->input('settings', []);

        return is_array($nested) && $nested !== [] ? $nested : $request->all();
    }

    /**
     * @param  array<int, string>  $errors
     */
    private function error(array $errors, int $status): JsonResponse
    {
        return response()->json([
            'valid' => false,
            'errors' => $errors,
        ], $status);
    }
}
