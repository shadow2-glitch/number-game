<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ComputerGame;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class AccountAndComputerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function claim(string $username): array
    {
        $response = $this->postJson('/api/accounts', ['username' => $username]);
        $response->assertCreated()->assertJsonPath('valid', true);

        return $response->json();
    }

    private function headers(array $account): array
    {
        return ['X-Account-Token' => $account['token']];
    }

    private function computerGame(array $account, array $settings = []): array
    {
        $response = $this->postJson('/api/computer/games', [
            'settings' => array_merge([
                'difficulty' => 'easy',
                'numbers' => 3,
                'time_limit' => 10,
                'target_limit' => 10,
                'operations' => ['+'],
                'required_operations' => 'any',
            ], $settings),
        ], $this->headers($account));

        $response->assertCreated()->assertJsonPath('valid', true);

        return $response->json('game');
    }

    private function setComputerGame(int $id, array $values): ComputerGame
    {
        $game = ComputerGame::findOrFail($id);

        if (! isset($values['opponents'])
            && (isset($values['computer_value']) || isset($values['computer_numbers']) || isset($values['computer_answer_at']))) {
            $opponents = $game->opponents ?? [];
            $first = $opponents[0] ?? [
                'name' => 'CPU Nova',
                'avatar' => 'purple',
                'difficulty' => $game->settings['difficulty'] ?? 'easy',
                'numbers' => $game->computer_numbers ?? [],
                'value' => $game->computer_value,
                'answerAt' => Carbon::now()->subMinute()->toIso8601String(),
            ];

            if (isset($values['computer_numbers'])) {
                $first['numbers'] = $values['computer_numbers'];
            }
            if (isset($values['computer_value'])) {
                $first['value'] = $values['computer_value'];
            }
            $first['answerAt'] = isset($values['computer_answer_at'])
                ? Carbon::parse($values['computer_answer_at'])->toIso8601String()
                : Carbon::now()->subMinute()->toIso8601String();

            $opponents[0] = $first;
            $values['opponents'] = $opponents;
        }

        $game->update($values);

        return $game->refresh();
    }

    public function test_username_claim_is_unique_case_insensitively_and_token_identifies_the_account(): void
    {
        $account = $this->claim('Alex_07');

        $this->assertSame('Alex_07', $account['username']);
        $this->assertNotEmpty($account['token']);
        $this->assertSame(hash('sha256', $account['token']), Account::firstOrFail()->token_hash);

        $this->postJson('/api/accounts', ['username' => 'alex_07'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'username_taken');

        $this->getJson('/api/accounts/me', $this->headers($account))
            ->assertOk()
            ->assertJsonPath('username', 'Alex_07');

        $this->getJson('/api/accounts/me', ['X-Account-Token' => str_repeat('a', 64)])
            ->assertStatus(401);
    }

    public function test_account_username_links_room_players_and_supports_friend_search(): void
    {
        $alex = $this->claim('Alex');
        $sam = $this->claim('Sam');

        $room = $this->postJson('/api/rooms', [
            'name' => 'IgnoredName',
            'settings' => ['difficulty' => 'easy', 'players' => 2],
        ], $this->headers($alex))->assertCreated()->json();

        $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'IgnoredToo'], $this->headers($sam))
            ->assertOk();

        $linked = Room::where('code', $room['code'])->firstOrFail()
            ->players()
            ->orderBy('id')
            ->get();

        $this->assertSame('Alex', $linked[0]->name);
        $this->assertSame('Sam', $linked[1]->name);
        $this->assertNotNull($linked[0]->account_id);
        $this->assertNotNull($linked[1]->account_id);

        $search = $this->getJson('/api/accounts/search?q=ale', $this->headers($sam))
            ->assertOk()
            ->json('results');

        $this->assertCount(1, $search);
        $this->assertTrue($search[0]['online']);
        $this->assertSame($room['code'], $search[0]['roomCode']);

        $this->getJson('/api/accounts/search?q=Sam')->assertStatus(401);
    }

    public function test_computer_game_requires_account_and_rejects_other_players_access(): void
    {
        $alex = $this->claim('Alex');
        $sam = $this->claim('Sam');

        $this->postJson('/api/computer/games', ['difficulty' => 'easy'])->assertStatus(401);

        $game = $this->computerGame($alex);

        $this->assertSame('playing', $game['status']);
        $this->assertCount(3, $game['numbers']);
        $this->assertLessThanOrEqual(10, $game['target']);
        $this->assertSame(2, $game['settings']['playerCount']);

        $this->getJson('/api/computer/games/'.$game['id'], $this->headers($sam))
            ->assertStatus(404);
    }

    public function test_exact_computer_answer_awards_two_points_and_updates_leaderboard(): void
    {
        $alex = $this->claim('Alex');
        $game = $this->computerGame($alex);
        $this->setComputerGame($game['id'], [
            'target' => 6,
            'player_numbers' => [1, 2, 3],
            'computer_numbers' => [1, 1, 1],
            'computer_value' => 3,
        ]);

        $response = $this->postJson('/api/computer/games/'.$game['id'].'/submit', [
            'expression' => '1 + 2 + 3',
        ], $this->headers($alex))->assertOk();

        $response->assertJsonPath('status', 'finished')
            ->assertJsonPath('result.points', 2)
            ->assertJsonPath('result.outcome', 'win')
            ->assertJsonPath('result.computerValue', 3);

        $this->getJson('/api/accounts/me', $this->headers($alex))
            ->assertOk()
            ->assertJsonPath('account.computerScore', 2)
            ->assertJsonPath('account.gamesPlayed', 1)
            ->assertJsonPath('account.wins', 1);

        $leaderboard = $this->getJson('/api/leaderboard?limit=10')->assertOk()->json('results');
        $this->assertSame('Alex', $leaderboard[0]['username']);
        $this->assertSame(2, $leaderboard[0]['computerScore']);
    }

    public function test_closest_computer_answer_awards_one_point_and_invalid_answers_do_not_lock(): void
    {
        $alex = $this->claim('Alex');
        $game = $this->computerGame($alex);
        $this->setComputerGame($game['id'], [
            'target' => 10,
            'player_numbers' => [1, 2, 3],
            'computer_numbers' => [2, 2, 2],
            'computer_value' => 15,
        ]);

        $this->postJson('/api/computer/games/'.$game['id'].'/submit', [
            'expression' => '9 + 9 + 9',
        ], $this->headers($alex))->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('locked', false);

        $this->assertSame('playing', ComputerGame::findOrFail($game['id'])->status);

        $this->postJson('/api/computer/games/'.$game['id'].'/submit', [
            'expression' => '1 + 2 + 3',
        ], $this->headers($alex))->assertOk()
            ->assertJsonPath('result.points', 1)
            ->assertJsonPath('result.outcome', 'win');
    }

    public function test_expired_computer_game_without_submission_scores_zero_and_records_the_game(): void
    {
        $alex = $this->claim('Alex');
        $game = $this->computerGame($alex);

        Carbon::setTestNow(Carbon::now()->addSeconds(11));

        $this->getJson('/api/computer/games/'.$game['id'], $this->headers($alex))
            ->assertOk()
            ->assertJsonPath('game.status', 'finished')
            ->assertJsonPath('game.result.points', 0)
            ->assertJsonPath('game.result.outcome', 'loss');

        $account = Account::firstOrFail();
        $this->assertSame(0, $account->computer_score);
        $this->assertSame(1, $account->computer_games_played);
        $this->assertSame(0, $account->computer_wins);
    }

    public function test_mic_toggle_and_signaling_are_limited_to_room_players_and_recipient(): void
    {
        $alex = $this->claim('Alex');
        $sam = $this->claim('Sam');

        $room = $this->postJson('/api/rooms', [
            'settings' => ['difficulty' => 'easy', 'players' => 2],
        ], $this->headers($alex))->assertCreated()->json();

        $alexPlayerId = $room['state']['you']['id'];
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', [], $this->headers($sam))
            ->assertOk()
            ->json();
        $samPlayerId = $player['state']['you']['id'];

        $this->postJson('/api/rooms/'.$room['code'].'/mic', ['enabled' => true], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('micEnabled', true);

        $samState = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json();

        $this->assertTrue($samState['players'][0]['micEnabled']);

        $this->postJson('/api/rooms/'.$room['code'].'/signals', [
            'toPlayerId' => $samPlayerId,
            'type' => 'offer',
            'payload' => ['sdp' => 'fake-offer', 'type' => 'offer'],
        ], ['X-Player-Token' => $room['token']])->assertOk();

        $signals = $this->getJson('/api/rooms/'.$room['code'].'/signals?after=0', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json('signals');

        $this->assertCount(1, $signals);
        $this->assertSame($alexPlayerId, $signals[0]['fromPlayerId']);
        $this->assertSame('offer', $signals[0]['type']);

        $alexSignals = $this->getJson('/api/rooms/'.$room['code'].'/signals?after=0', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json('signals');
        $this->assertSame([], $alexSignals);

        $this->postJson('/api/rooms/'.$room['code'].'/mic', ['enabled' => true], [
            'X-Player-Token' => str_repeat('c', 48),
        ])->assertStatus(403);
    }
}
