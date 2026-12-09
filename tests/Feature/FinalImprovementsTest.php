<?php

namespace Tests\Feature;

use App\Models\ComputerGame;
use App\Models\GameResearchRecord;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class FinalImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function room(array $settings = [], string $name = 'Alex', string $avatar = 'purple'): array
    {
        $response = $this->postJson('/api/rooms', [
            'name' => $name,
            'avatar' => $avatar,
            'settings' => array_merge([
                'difficulty' => 'easy',
                'players' => 3,
                'numbers' => 3,
                'time_limit' => 10,
                'target_limit' => 10,
                'operations' => ['+'],
                'required_operations' => 'any',
                'win_condition' => 'rounds',
                'win_value' => 3,
            ], $settings),
        ]);

        $response->assertCreated();

        return $response->json();
    }

    private function join(array $room, string $name, string $avatar = 'blue'): array
    {
        $response = $this->postJson('/api/rooms/'.$room['code'].'/join', [
            'name' => $name,
            'avatar' => $avatar,
        ]);
        $response->assertOk();

        return $response->json();
    }

    private function start(array $room): array
    {
        return $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();
    }

    private function setNumbers(string $code, string $token, array $numbers, ?int $target = null): void
    {
        $room = Room::where('code', $code)->firstOrFail();

        if ($target !== null) {
            $room->update(['target' => $target]);
        }

        $room->players()->where('token', hash('sha256', $token))
            ->update(['private_numbers' => $numbers]);
    }

    private function claim(string $username): array
    {
        return $this->postJson('/api/accounts', ['username' => $username])
            ->assertCreated()
            ->json();
    }

    public function test_guest_avatar_is_stored_and_duplicate_room_identities_are_rejected(): void
    {
        $room = $this->room();
        $this->assertSame('purple', $room['state']['players'][0]['avatar']);

        $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'alex'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'duplicate_player');

        $sam = $this->join($room, 'Sam', 'cyan');
        $this->assertSame('cyan', $sam['state']['players'][1]['avatar']);

        $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'SAM'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'duplicate_player');
    }

    public function test_room_settings_can_change_while_waiting_but_lock_during_play(): void
    {
        $room = $this->room();
        $sam = $this->join($room, 'Sam');

        $this->postJson('/api/rooms/'.$room['code'].'/settings', [
            'settings' => ['time_limit' => 45],
        ], ['X-Player-Token' => $sam['token']])
            ->assertStatus(403);

        $this->postJson('/api/rooms/'.$room['code'].'/settings', [
            'settings' => ['time_limit' => 45],
        ], ['X-Player-Token' => $room['token']])
            ->assertOk()
            ->assertJsonPath('settings.timeLimit', 45);

        $this->start($room);

        $this->postJson('/api/rooms/'.$room['code'].'/settings', [
            'settings' => ['time_limit' => 15],
        ], ['X-Player-Token' => $room['token']])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'settings_locked');
    }

    public function test_host_can_cancel_a_round_and_players_can_view_history(): void
    {
        $room = $this->room();
        $this->join($room, 'Sam');
        $this->start($room);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3], 6);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('valid', true);

        $this->postJson('/api/rooms/'.$room['code'].'/cancel', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('status', 'waiting');

        $history = $this->getJson('/api/rooms/'.$room['code'].'/history', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame(1, $history['roundCount']);
        $this->assertSame('cancelled', $history['rounds'][0]['status']);
        $this->assertSame(0, $history['rounds'][0]['results'][0]['points']);
        $this->assertSame(2, GameResearchRecord::where('game_type', 'multiplayer')->count());
    }

    public function test_host_can_end_a_scored_game_and_history_announces_the_winner(): void
    {
        $room = $this->room();
        $sam = $this->join($room, 'Sam');
        $this->start($room);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3], 6);
        $this->setNumbers($room['code'], $sam['token'], [1, 1, 1]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();
        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 1 + 1'], [
            'X-Player-Token' => $sam['token'],
        ])->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(11));
        $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk();

        $ended = $this->postJson('/api/rooms/'.$room['code'].'/end', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('finished', $ended['status']);
        $this->assertSame('Alex', $ended['winner']['name']);
        $this->assertSame('ended', $ended['winner']['reason']);

        $history = $this->getJson('/api/rooms/'.$room['code'].'/history', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();
        $this->assertSame('Alex', $history['winner']['name']);
        $this->assertSame(2, $history['rounds'][0]['results'][0]['points']);
    }

    public function test_host_can_return_a_finished_room_to_the_lobby_for_a_new_match(): void
    {
        $room = $this->room();
        $sam = $this->join($room, 'Sam');
        $this->start($room);

        $this->postJson('/api/rooms/'.$room['code'].'/end', [], [
            'X-Player-Token' => $sam['token'],
        ])->assertStatus(403);

        $this->postJson('/api/rooms/'.$room['code'].'/end', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('status', 'finished');

        $state = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();
        $this->assertSame('finished', $state['status']);

        $this->postJson('/api/rooms/'.$room['code'].'/reset', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('status', 'waiting');

        $lobby = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('waiting', $lobby['status']);
        $this->assertSame(0, $lobby['roundNumber']);
        $this->assertNull($lobby['winner']);
        $this->assertSame(0, $lobby['players'][0]['score']);
        $this->assertSame($room['code'], $lobby['code']);
    }

    public function test_disconnected_player_can_reconnect_with_the_same_private_numbers_and_cannot_resubmit(): void
    {
        $room = $this->room();
        $sam = $this->join($room, 'Sam');
        $this->start($room);
        $this->setNumbers($room['code'], $sam['token'], [2, 3, 4], 9);

        $roomModel = Room::where('code', $room['code'])->firstOrFail();
        $roomModel->players()
            ->where('token', hash('sha256', $sam['token']))
            ->update(['last_seen_at' => now()->subMinutes(5)]);

        $reconnected = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $sam['token'],
        ])->assertOk()->json();

        $this->assertSame([2, 3, 4], $reconnected['you']['privateNumbers']);
        $this->assertSame('playing', $reconnected['status']);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '2 + 3 + 4'], [
            'X-Player-Token' => $sam['token'],
        ])->assertOk()->assertJsonPath('locked', true);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '2 + 3 + 4'], [
            'X-Player-Token' => $sam['token'],
        ])->assertStatus(409)->assertJsonPath('error.code', 'already_submitted');
    }

    public function test_multiple_computer_opponents_follow_the_same_rules_and_respect_the_player_limit(): void
    {
        $account = $this->claim('Alex');

        $response = $this->postJson('/api/computer/games', [
            'difficulty' => 'challenging',
            'computers' => 3,
            'settings' => [
                'difficulty' => 'challenging',
                'numbers' => 3,
                'time_limit' => 30,
                'target_limit' => 50,
                'operations' => ['+', '-', '*'],
                'required_operations' => 'any',
            ],
        ], ['X-Account-Token' => $account['token']]);

        $response->assertCreated();
        $game = $response->json('game');

        $this->assertSame(4, $game['settings']['playerCount']);
        $this->assertCount(3, $game['opponents']);
        $this->assertSame(
            ['CPU Nova', 'CPU Pixel', 'CPU Byte'],
            array_column($game['opponents'], 'name')
        );

        $stored = ComputerGame::findOrFail($game['id']);
        $opponents = $stored->opponents;
        $opponents[0]['value'] = 9;
        $opponents[1]['value'] = 20;
        $opponents[2]['value'] = 2;
        foreach ($opponents as $index => $opponent) {
            $opponents[$index]['answerAt'] = now()->subMinute()->toIso8601String();
        }

        $stored->update([
            'target' => 10,
            'player_numbers' => [1, 2, 3],
            'opponents' => $opponents,
        ]);

        $this->postJson('/api/computer/games/'.$game['id'].'/submit', [
            'expression' => '1 + 2 + 3',
        ], ['X-Account-Token' => $account['token']])
            ->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('result.points', 0)
            ->assertJsonPath('result.opponents.0.value', 9)
            ->assertJsonPath('result.opponents.0.points', 1);

        $this->assertSame(4, GameResearchRecord::where('computer_game_id', $game['id'])->count());
    }

    public function test_supported_computer_difficulties_create_valid_games(): void
    {
        $account = $this->claim('Alex');

        foreach (['easy' => 'easy', 'balanced' => 'balanced', 'challenging' => 'challenging'] as $input => $expected) {
            $game = $this->postJson('/api/computer/games', [
                'difficulty' => $input,
                'computers' => 1,
            ], ['X-Account-Token' => $account['token']])
                ->assertCreated()
                ->json('game');

            $this->assertSame($expected, $game['settings']['difficulty']);
            $this->assertSame($expected, $game['opponents'][0]['difficulty']);
        }
    }

    public function test_multiplayer_next_round_starts_only_when_every_player_is_ready(): void
    {
        $room = $this->room(['win_condition' => 'score', 'win_value' => 10]);
        $sam = $this->join($room, 'Sam');
        $this->start($room);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3], 6);
        $this->setNumbers($room['code'], $sam['token'], [1, 1, 1]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();
        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 1 + 1'], [
            'X-Player-Token' => $sam['token'],
        ])->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(11));
        $waiting = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('waiting', $waiting['status']);
        $this->assertFalse($waiting['autoNext']);
        $this->assertSame(2, $waiting['players'][0]['score']);
        $this->assertSame([1, 2, 3], $waiting['lastRound']['results'][0]['numbers']);

        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertStatus(409)->assertJsonPath('error.code', 'not_all_ready');

        $this->postJson('/api/rooms/'.$room['code'].'/ready', ['ready' => true], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('allReady', false);

        $stillWaiting = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();
        $this->assertSame('waiting', $stillWaiting['status']);
        $this->assertTrue($stillWaiting['you']['ready']);

        $this->postJson('/api/rooms/'.$room['code'].'/ready', ['ready' => true], [
            'X-Player-Token' => $sam['token'],
        ])->assertOk();

        $next = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('playing', $next['status']);
        $this->assertSame(2, $next['roundNumber']);
    }

    public function test_computer_match_continues_until_the_winning_score_is_reached(): void
    {
        $account = $this->claim('Alex');

        $match = $this->postJson('/api/computer/matches', [
            'difficulty' => 'easy',
            'computers' => 1,
            'settings' => [
                'difficulty' => 'easy',
                'numbers' => 3,
                'time_limit' => 10,
                'target_limit' => 10,
                'operations' => ['+'],
                'required_operations' => 'any',
                'win_condition' => 'score',
                'win_value' => 5,
            ],
        ], ['X-Account-Token' => $account['token']])
            ->assertCreated()
            ->json('match');

        $this->assertSame('playing', $match['status']);
        $this->assertSame(1, $match['game']['roundNumber']);

        $playRound = function (int $gameId, int $target, int $computerValue, string $expression) use ($account): array {
            $stored = ComputerGame::findOrFail($gameId);
            $opponents = $stored->opponents;
            $opponents[0]['value'] = $computerValue;
            $opponents[0]['answerAt'] = now()->subMinute()->toIso8601String();
            $stored->update([
                'target' => $target,
                'player_numbers' => [1, 2, 3],
                'opponents' => $opponents,
            ]);

            return $this->postJson('/api/computer/games/'.$gameId.'/submit', [
                'expression' => $expression,
            ], ['X-Account-Token' => $account['token']])
                ->assertOk()
                ->json();
        };

        $first = $playRound($match['game']['id'], 6, 3, '1 + 2 + 3');
        $this->assertSame(2, $first['result']['points']);

        Carbon::setTestNow(Carbon::now()->addSeconds(4));
        $intermission = $this->getJson('/api/computer/matches/'.$match['id'], [
            'X-Account-Token' => $account['token'],
        ])->assertOk()->json('match');
        $this->assertSame('intermission', $intermission['status']);

        $secondRound = $this->postJson('/api/computer/matches/'.$match['id'].'/continue', [], [
            'X-Account-Token' => $account['token'],
        ])->assertOk()->json('match');

        $this->assertSame('playing', $secondRound['status']);
        $this->assertSame(2, $secondRound['game']['roundNumber']);
        $this->assertSame(2, $secondRound['humanScore']);

        $playRound($secondRound['game']['id'], 6, 3, '1 + 2 + 3');

        $thirdRound = $this->postJson('/api/computer/matches/'.$match['id'].'/continue', [], [
            'X-Account-Token' => $account['token'],
        ])->assertOk()->json('match');

        $this->assertSame(3, $thirdRound['game']['roundNumber']);
        $this->assertSame(4, $thirdRound['humanScore']);

        $playRound($thirdRound['game']['id'], 10, 14, '1 + 2 + 3');

        $finished = $this->getJson('/api/computer/matches/'.$match['id'], [
            'X-Account-Token' => $account['token'],
        ])->assertOk()->json('match');

        $this->assertSame('finished', $finished['status']);
        $this->assertSame(5, $finished['humanScore']);
        $this->assertSame('Alex', $finished['winnerName']);
        $this->assertSame('human', $finished['winnerType']);
    }

    public function test_computer_match_can_be_quit_mid_game(): void
    {
        $account = $this->claim('Alex');
        $match = $this->postJson('/api/computer/matches', [
            'difficulty' => 'easy',
            'computers' => 1,
        ], ['X-Account-Token' => $account['token']])
            ->assertCreated()
            ->json('match');

        $quit = $this->postJson('/api/computer/matches/'.$match['id'].'/quit', [], [
            'X-Account-Token' => $account['token'],
        ])->assertOk()->json('match');

        $this->assertSame('abandoned', $quit['status']);
        $this->assertSame('finished', $quit['game']['status']);
        $this->assertSame('abandoned', $quit['game']['result']['outcome']);
    }

    public function test_claimed_multiplayer_points_are_added_to_the_general_leaderboard(): void
    {
        $alex = $this->claim('Alex');
        $sam = $this->claim('Sam');

        $room = $this->postJson('/api/rooms', [
            'settings' => [
                'difficulty' => 'easy',
                'players' => 3,
                'numbers' => 3,
                'time_limit' => 10,
                'target_limit' => 10,
                'operations' => ['+'],
                'required_operations' => 'any',
                'win_condition' => 'rounds',
                'win_value' => 3,
            ],
        ], ['X-Account-Token' => $alex['token']])->assertCreated()->json();

        $joined = $this->postJson('/api/rooms/'.$room['code'].'/join', [], [
            'X-Account-Token' => $sam['token'],
        ])->assertOk()->json();

        $this->start($room);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3], 6);
        $this->setNumbers($room['code'], $joined['token'], [1, 1, 1]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();
        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 1 + 1'], [
            'X-Player-Token' => $joined['token'],
        ])->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(11));
        $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk();

        $leaderboard = $this->getJson('/api/leaderboard?limit=10')->assertOk()->json('results');
        $this->assertSame('Alex', $leaderboard[0]['username']);
        $this->assertSame(2, $leaderboard[0]['score']);
        $this->assertSame(2, $leaderboard[0]['multiplayerScore']);
        $this->assertSame(1, $leaderboard[0]['gamesPlayed']);
    }

    public function test_research_export_requires_the_configured_token_and_excludes_account_secrets(): void
    {
        $account = $this->claim('Alex');
        $game = $this->postJson('/api/computer/games', [
            'difficulty' => 'easy',
            'settings' => [
                'difficulty' => 'easy',
                'numbers' => 3,
                'time_limit' => 10,
                'target_limit' => 10,
                'operations' => ['+'],
                'required_operations' => 'any',
            ],
        ], ['X-Account-Token' => $account['token']])->assertCreated()->json('game');

        $stored = ComputerGame::findOrFail($game['id']);
        $opponents = $stored->opponents;
        $opponents[0]['value'] = 3;
        $opponents[0]['answerAt'] = now()->subMinute()->toIso8601String();
        $stored->update([
            'target' => 6,
            'player_numbers' => [1, 2, 3],
            'opponents' => $opponents,
        ]);

        $this->postJson('/api/computer/games/'.$game['id'].'/submit', [
            'expression' => '1 + 2 + 3',
        ], ['X-Account-Token' => $account['token']])->assertOk();

        config(['services.research.export_token' => 'test-export-token']);

        $this->get('/api/research/records.csv')->assertStatus(403);

        $csv = $this->get('/api/research/records.csv', [
            'X-Research-Token' => 'test-export-token',
        ])->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $body = $csv->streamedContent();
        $this->assertStringContainsString('Alex', $body);
        $this->assertStringContainsString('CPU Nova', $body);
        $this->assertStringContainsString('1 + 2 + 3', $body);
        $this->assertStringNotContainsString($account['token'], $body);
        $this->assertStringNotContainsString('token_hash', $body);
    }
}
