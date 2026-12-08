<?php

namespace App\Multiplayer;

use App\Models\RoomPlayer;
use Illuminate\Database\Eloquent\Collection;

final class ScoringService
{
    /**
     * Score a finished round from server-side submissions only.
     *
     * @param  Collection<int, RoomPlayer>  $players
     * @return array<string, mixed>
     */
    public function score(Collection $players, int $target): array
    {
        $entries = [];

        foreach ($players as $player) {
            $submission = $player->submission;
            $submitted = is_array($submission)
                && ! empty($submission['valid'])
                && array_key_exists('value', $submission);

            $value = $submitted ? (int) $submission['value'] : null;
            $distance = $submitted ? abs($value - $target) : null;

            $entries[] = [
                'playerId' => $player->id,
                'name' => $player->name,
                'avatar' => $player->avatar ?: 'blue',
                'numbers' => $player->private_numbers ?? [],
                'submitted' => $submitted,
                'expression' => $submitted ? (string) ($submission['expression'] ?? '') : null,
                'value' => $value,
                'distance' => $distance,
                'exact' => $submitted && $distance === 0,
                'best' => false,
                'points' => 0,
                'outcome' => $submitted ? 'valid' : 'no_answer',
            ];
        }

        $withAnswers = array_values(array_filter(
            $entries,
            fn (array $entry): bool => $entry['submitted']
        ));

        if ($withAnswers === []) {
            return [
                'results' => $entries,
                'bestIds' => [],
                'tied' => false,
                'anySubmission' => false,
                'exact' => false,
            ];
        }

        $distances = array_column($withAnswers, 'distance');
        $bestDistance = min($distances);
        $exact = $bestDistance === 0;
        $points = $exact ? 2 : 1;
        $bestIds = [];

        foreach ($entries as $index => $entry) {
            if (! $entry['submitted'] || $entry['distance'] !== $bestDistance) {
                continue;
            }

            $entries[$index]['best'] = true;
            $entries[$index]['points'] = $points;
            $entries[$index]['outcome'] = $exact ? 'exact' : 'closest';
            $bestIds[] = $entry['playerId'];
        }

        foreach ($entries as $index => $entry) {
            if ($entry['submitted'] && ! $entry['best']) {
                $entries[$index]['outcome'] = 'not_best';
            }
        }

        return [
            'results' => $entries,
            'bestIds' => $bestIds,
            'tied' => count($bestIds) > 1,
            'anySubmission' => true,
            'exact' => $exact,
        ];
    }
}
