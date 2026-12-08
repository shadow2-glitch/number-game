<?php

namespace Tests\Feature;

use App\Models\GameRound;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ScoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function game(array $settings = [], int $players = 3): array
    {
        $defaults = [
            'difficulty' => 'easy',
            'players' => 3,
            'numbers' => 3,
            'time_limit' => 10,
            'target_limit' => 20,
            'operations' => ['+'],
            'required_operations' => 'any',
            'win_condition' => 'rounds',
            'win_value' => 3,
        ];

        $response = $this->postJson('/api/rooms', [
            'name' => 'Alex',
            'settings' => array_merge($defaults, $settings),
        ]);
        $response->assertCreated();

        $game = [
            'code' => $response->json('code'),
            'tokens' => [$response->json('token')],
            'names' => ['Alex'],
        ];

        foreach (['Sam', 'Kim', 'Lee', 'Max'] as $index => $name) {
            if ($index >= $players - 1) {
                break;
            }

            $join = $this->postJson('/api/rooms/'.$game['code'].'/join', ['name' => $name]);
            $join->assertOk();
            $game['tokens'][] = $join->json('token');
            $game['names'][] = $name;
        }

        return $game;
    }

    private function start(array $game): void
    {
        $state = $this->getJson('/api/rooms/'.$game['code'].'/state', [
            'X-Player-Token' => $game['tokens'][0],
        ])->assertOk()->json();

        if ($state['status'] === 'playing') {
            return;
        }

        if (($state['roundNumber'] ?? 0) > 0) {
            foreach ($game['tokens'] as $token) {
                $this->postJson('/api/rooms/'.$game['code'].'/ready', ['ready' => true], [
                    'X-Player-Token' => $token,
                ]);
            }

            $state = $this->getJson('/api/rooms/'.$game['code'].'/state', [
                'X-Player-Token' => $game['tokens'][0],
            ])->assertOk()->json();

            if ($state['status'] === 'playing') {
                return;
            }
        }

        $this->postJson('/api/rooms/'.$game['code'].'/start', [], [
            'X-Player-Token' => $game['tokens'][0],
        ])->assertOk();
    }

    private function setRound(array $game, int $target, array $numbersByToken): void
    {
        $room = Room::where('code', $game['code'])->firstOrFail();
        $room->update(['target' => $target]);

        foreach ($numbersByToken as $token => $numbers) {
            $room->players()->where('token', hash('sha256', $token))
                ->update(['private_numbers' => $numbers]);
        }
    }

    private function submit(array $game, string $token, string $expression): array
    {
        return $this->postJson('/api/rooms/'.$game['code'].'/submit', ['expression' => $expression], [
            'X-Player-Token' => $token,
        ])->assertOk()->json();
    }

    private function expireState(array $game, string $token = ''): array
    {
        Carbon::setTestNow(Carbon::now()->addSeconds(11));

        return $this->getJson('/api/rooms/'.$game['code'].'/state', [
            'X-Player-Token' => $token ?: $game['tokens'][0],
        ])->assertOk()->json();
    }

    public function test_exact_answer_earns_two_points_and_missing_answer_earns_zero(): void
    {
        $game = $this->game();
        $this->start($game);
        $this->setRound($game, 6, [
            $game['tokens'][0] => [1, 2, 3],
            $game['tokens'][1] => [1, 1, 1],
        ]);

        $this->submit($game, $game['tokens'][0], '1 + 2 + 3');
        $this->submit($game, $game['tokens'][1], '1 + 1 + 1');

        $state = $this->expireState($game);

        $this->assertSame(2, $state['players'][0]['score']);
        $this->assertSame(0, $state['players'][1]['score']);
        $this->assertSame(0, $state['players'][2]['score']);
        $this->assertSame('exact', $state['lastRound']['results'][0]['outcome']);
        $this->assertSame('no_answer', $state['lastRound']['results'][2]['outcome']);
        $this->assertSame('completed', $state['lastRound']['status']);
        $this->assertSame(1, GameRound::where('room_id', Room::where('code', $game['code'])->firstOrFail()->id)->count());
    }

    public function test_closest_answer_earns_one_point_when_nobody_is_exact(): void
    {
        $game = $this->game();
        $this->start($game);
        $this->setRound($game, 10, [
            $game['tokens'][0] => [1, 2, 3],
            $game['tokens'][1] => [1, 1, 1],
        ]);

        $this->submit($game, $game['tokens'][0], '1 + 2 + 3');
        $this->submit($game, $game['tokens'][1], '1 + 1 + 1');

        $state = $this->expireState($game);

        $this->assertSame(1, $state['players'][0]['score']);
        $this->assertSame(0, $state['players'][1]['score']);
        $this->assertSame('closest', $state['lastRound']['results'][0]['outcome']);
        $this->assertFalse($state['lastRound']['tied']);
    }

    public function test_tied_exact_answers_award_both_and_start_a_tiebreak(): void
    {
        $game = $this->game();
        $this->start($game);
        $this->setRound($game, 6, [
            $game['tokens'][0] => [1, 2, 3],
            $game['tokens'][1] => [2, 2, 2],
        ]);

        $this->submit($game, $game['tokens'][0], '1 + 2 + 3');
        $this->submit($game, $game['tokens'][1], '2 + 2 + 2');

        $state = $this->expireState($game);

        $this->assertSame(2, $state['players'][0]['score']);
        $this->assertSame(2, $state['players'][1]['score']);
        $this->assertTrue($state['lastRound']['tied']);
        $this->assertSame('playing', $state['status']);
        $this->assertSame('tiebreak', $state['roundKind']);

        $outside = $this->getJson('/api/rooms/'.$game['code'].'/state', [
            'X-Player-Token' => $game['tokens'][2],
        ])->assertOk()->json();

        $this->assertSame([], $outside['you']['privateNumbers']);
    }

    public function test_tied_closest_answers_award_both_and_start_a_tiebreak(): void
    {
        $game = $this->game();
        $this->start($game);
        $this->setRound($game, 10, [
            $game['tokens'][0] => [1, 2, 3],
            $game['tokens'][1] => [2, 2, 2],
        ]);

        $this->submit($game, $game['tokens'][0], '1 + 2 + 3');
        $this->submit($game, $game['tokens'][1], '2 + 2 + 2');

        $state = $this->expireState($game);

        $this->assertSame(1, $state['players'][0]['score']);
        $this->assertSame(1, $state['players'][1]['score']);
        $this->assertSame('tiebreak', $state['roundKind']);
    }

    public function test_no_submissions_cancels_and_replays_the_round(): void
    {
        $game = $this->game();
        $this->start($game);

        $state = $this->expireState($game);

        $this->assertSame('playing', $state['status']);
        $this->assertSame(1, $state['roundNumber']);
        $this->assertSame('cancelled', $state['lastRound']['status']);
        $this->assertFalse($state['lastRound']['anySubmission']);
        $this->assertSame(0, $state['players'][0]['score']);
        $this->assertSame(10, $state['countdown']['remainingSeconds']);
    }

    public function test_fixed_rounds_announce_the_highest_scoring_winner(): void
    {
        $game = $this->game(['win_value' => 3]);

        for ($round = 1; $round <= 3; $round += 1) {
            $this->start($game);
            $this->setRound($game, 6, [
                $game['tokens'][0] => [1, 2, 3],
                $game['tokens'][1] => [1, 1, 1],
            ]);
            $this->submit($game, $game['tokens'][0], '1 + 2 + 3');
            $this->submit($game, $game['tokens'][1], '1 + 1 + 1');
            $state = $this->expireState($game);
        }

        $this->assertSame('finished', $state['status']);
        $this->assertSame('Alex', $state['winner']['name']);
        $this->assertSame('rounds', $state['winner']['reason']);
        $this->assertSame(6, $state['players'][0]['score']);
    }

    public function test_reaching_the_winning_score_announces_the_winner(): void
    {
        $game = $this->game(['win_condition' => 'score', 'win_value' => 5]);
        $room = Room::where('code', $game['code'])->firstOrFail();
        $room->players()->where('token', hash('sha256', $game['tokens'][0]))->update(['score' => 4]);

        $this->start($game);
        $this->setRound($game, 6, [$game['tokens'][0] => [1, 2, 3]]);
        $this->submit($game, $game['tokens'][0], '1 + 2 + 3');

        $state = $this->expireState($game);

        $this->assertSame('finished', $state['status']);
        $this->assertSame('Alex', $state['winner']['name']);
        $this->assertSame('score', $state['winner']['reason']);
        $this->assertSame(6, $state['players'][0]['score']);
    }
}
