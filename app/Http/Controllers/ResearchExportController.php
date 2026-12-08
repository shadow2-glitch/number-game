<?php

namespace App\Http\Controllers;

use App\Models\GameResearchRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResearchExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse|Response
    {
        $configuredToken = (string) config('services.research.export_token', '');
        $providedToken = (string) $request->header('X-Research-Token', '');

        if ($configuredToken === '' || $providedToken === '' || ! hash_equals($configuredToken, $providedToken)) {
            return response('Research export is disabled or unauthorized.', 403);
        }

        $columns = [
            'id',
            'game_type',
            'room_id',
            'computer_game_id',
            'round_number',
            'round_kind',
            'target',
            'settings_json',
            'player_name',
            'player_type',
            'avatar',
            'strategy_expression',
            'submitted_value',
            'distance',
            'exact',
            'best',
            'points',
            'outcome',
            'submitted_at',
            'created_at',
        ];

        return response()->streamDownload(function () use ($columns): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $columns);

            GameResearchRecord::query()
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($output): void {
                    foreach ($records as $record) {
                        fputcsv($output, [
                            $record->id,
                            $record->game_type,
                            $record->room_id,
                            $record->computer_game_id,
                            $record->round_number,
                            $record->round_kind,
                            $record->target,
                            json_encode($record->settings ?? []),
                            $record->player_name,
                            $record->player_type,
                            $record->avatar,
                            $record->strategy_expression,
                            $record->submitted_value,
                            $record->distance,
                            $record->exact ? 'true' : 'false',
                            $record->best ? 'true' : 'false',
                            $record->points,
                            $record->outcome,
                            $record->submitted_at?->toIso8601String(),
                            $record->created_at?->toIso8601String(),
                        ]);
                    }
                });

            fclose($output);
        }, 'target-number-research-records.csv', [
            'Content-Type' => 'text/csv',
            'Cache-Control' => 'no-store',
        ]);
    }
}
