<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomPlayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class MultiplayerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createRoom(string $name = 'Alex', array $overrides = []): array
    {
        $settings = array_merge([
            'difficulty' => 'easy',
            'players' => 3,
            'numbers' => 3,
            'time_limit' => 30,
            'target_limit' => 10,
            'operations' => ['+'],
            'required_operations' => 'any',
        ], $overrides);

        $response = $this->postJson('/api/rooms', [
            'name' => $name,
            'settings' => $settings,
        ]);

        $response->assertCreated();

        return $response->json();
    }

    public function test_host_creates_a_room_with_a_unique_code_and_becomes_a_player(): void
    {
        $first = $this->createRoom('Alex');
        $second = $this->createRoom('Sam');

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $first['code']);
        $this->assertNotSame($first['code'], $second['code']);
        $this->assertNotEmpty($first['token']);
        $this->assertTrue($first['isHost']);
        $this->assertSame('Alex', $first['state']['you']['name']);
        $this->assertTrue($first['state']['you']['host']);
        $this->assertCount(1, $first['state']['players']);
        $this->assertSame('waiting', $first['state']['status']);
    }

    public function test_two_to_five_players_can_join_and_a_sixth_is_rejected(): void
    {
        $room = $this->createRoom('Alex', ['players' => 5]);
        $tokens = [$room['token']];

        foreach (['Sam', 'Kim', 'Lee', 'Max'] as $name) {
            $response = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => $name]);
            $response->assertOk();
            $tokens[] = $response->json('token');
            $this->assertCount(count($tokens), $response->json('state.players'));
        }

        $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sixth'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'room_full');

        $this->assertCount(5, Room::where('code', $room['code'])->firstOrFail()->players);
    }

    public function test_only_the_host_can_start_the_game_and_private_numbers_are_generated(): void
    {
        $room = $this->createRoom('Alex');
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sam'])->json();

        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $player['token'],
        ])->assertStatus(403)->assertJsonPath('error.code', 'forbidden');

        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('status', 'playing');

        $hostState = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $playerState = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json();

        $this->assertSame('playing', $hostState['status']);
        $this->assertNotNull($hostState['countdown']['endsAt']);
        $this->assertGreaterThan(0, $hostState['countdown']['remainingSeconds']);
        $this->assertCount(3, $hostState['you']['privateNumbers']);
        $this->assertCount(3, $playerState['you']['privateNumbers']);
        $this->assertSame(2, $hostState['settings']['playerCount']);
    }

    public function test_state_does_not_expose_other_players_numbers_or_submissions(): void
    {
        $room = $this->createRoom('Alex');
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sam'])->json();

        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();

        $this->setTarget($room['code'], 6);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3]);
        $this->setNumbers($room['code'], $player['token'], [2, 2, 2]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('valid', true);

        $playerState = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json();

        $this->assertSame([2, 2, 2], $playerState['you']['privateNumbers']);
        $this->assertNull($playerState['you']['submission']);
        $this->assertArrayNotHasKey('privateNumbers', $playerState['players'][0]);
        $this->assertArrayNotHasKey('submission', $playerState['players'][0]);
        $this->assertArrayNotHasKey('expression', $playerState['players'][0]);
        $this->assertTrue($playerState['players'][0]['submitted']);
    }

    public function test_state_requires_a_valid_player_token(): void
    {
        $room = $this->createRoom('Alex');

        $this->getJson('/api/rooms/'.$room['code'].'/state')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');

        $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => str_repeat('b', 48),
        ])->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_countdown_uses_server_time_and_replays_an_empty_round(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00'));

        $room = $this->createRoom('Alex', ['time_limit' => 10]);
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sam'])->json();
        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();

        $state = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame(10, $state['countdown']['remainingSeconds']);
        $this->assertSame(Carbon::now()->getTimestamp() * 1000, $state['serverNow']);

        Carbon::setTestNow(Carbon::now()->addSeconds(11));

        $replayed = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('playing', $replayed['status']);
        $this->assertSame(1, $replayed['roundNumber']);
        $this->assertSame(10, $replayed['countdown']['remainingSeconds']);
        $this->assertSame('cancelled', $replayed['lastRound']['status']);
        $this->assertFalse($replayed['lastRound']['anySubmission']);

        $this->setTarget($room['code'], 6);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3]);
        $this->setNumbers($room['code'], $player['token'], [1, 1, 1]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->assertJsonPath('valid', true);
        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 1 + 1'], [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->assertJsonPath('valid', true);

        Carbon::setTestNow(Carbon::now()->addSeconds(11));

        $finished = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $room['token'],
        ])->assertOk()->json();

        $this->assertSame('waiting', $finished['status']);
        $this->assertSame('completed', $finished['lastRound']['status']);
        $this->assertSame(2, $finished['players'][0]['score']);
        $this->assertSame(0, $finished['players'][1]['score']);
    }

    public function test_submission_validation_and_answer_locking(): void
    {
        $room = $this->createRoom('Alex');
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sam'])->json();

        $this->postJson('/api/rooms/'.$room['code'].'/start', [], [
            'X-Player-Token' => $room['token'],
        ])->assertOk();

        $this->setTarget($room['code'], 6);
        $this->setNumbers($room['code'], $room['token'], [1, 2, 3]);
        $this->setNumbers($room['code'], $player['token'], [2, 2, 2]);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $room['token'],
        ])->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('locked', true);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 4'], [
            'X-Player-Token' => $room['token'],
        ])->assertStatus(409)->assertJsonPath('error.code', 'already_submitted');

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '1 + 2 + 3'], [
            'X-Player-Token' => $player['token'],
        ])->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('errors.0.code', 'unauthorized_numbers');

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '2 + 2 + 2'], [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->assertJsonPath('valid', true);

        $this->postJson('/api/rooms/'.$room['code'].'/submit', ['expression' => '2 + 2 + 2'], [
            'X-Player-Token' => str_repeat('a', 48),
        ])->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_disconnected_host_is_replaced_and_expired_rooms_reject_joins(): void
    {
        $room = $this->createRoom('Alex');
        $player = $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Sam'])->json();

        RoomPlayer::where('token', hash('sha256', $room['token']))
            ->update(['last_seen_at' => now()->subMinutes(5)]);

        $promoted = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json();

        $this->assertTrue($promoted['you']['host']);
        $this->assertFalse($promoted['players'][0]['connected']);
        $this->assertTrue($promoted['players'][1]['connected']);

        Room::where('code', $room['code'])->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/rooms/'.$room['code'].'/join', ['name' => 'Lee'])
            ->assertStatus(410)
            ->assertJsonPath('error.code', 'room_expired');

        $expired = $this->getJson('/api/rooms/'.$room['code'].'/state', [
            'X-Player-Token' => $player['token'],
        ])->assertOk()->json();
        $this->assertSame('expired', $expired['status']);
    }

    private function setTarget(string $code, int $target): void
    {
        Room::where('code', $code)->update(['target' => $target]);
    }

    private function setNumbers(string $code, string $token, array $numbers): void
    {
        $room = Room::where('code', $code)->firstOrFail();
        $room->players()->where('token', hash('sha256', $token))
            ->update(['private_numbers' => $numbers]);
    }
}
