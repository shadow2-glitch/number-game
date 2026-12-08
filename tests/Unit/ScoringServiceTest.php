<?php

namespace Tests\Unit;

use App\Models\RoomPlayer;
use App\Multiplayer\ScoringService;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

final class ScoringServiceTest extends TestCase
{
    private function players(array $submissions): Collection
    {
        $players = [];

        foreach ($submissions as $name => $submission) {
            $players[] = new RoomPlayer([
                'name' => $name,
                'submission' => $submission,
            ]);
        }

        return new Collection($players);
    }

    private function submission(int $value): array
    {
        return ['valid' => true, 'value' => $value, 'expression' => (string) $value];
    }

    public function test_exact_answer_earns_two_points_and_others_earn_nothing(): void
    {
        $result = (new ScoringService)->score($this->players([
            'Alex' => $this->submission(10),
            'Sam' => $this->submission(8),
            'Kim' => null,
        ]), 10);

        $this->assertSame(2, $result['results'][0]['points']);
        $this->assertSame('exact', $result['results'][0]['outcome']);
        $this->assertSame(0, $result['results'][1]['points']);
        $this->assertSame('not_best', $result['results'][1]['outcome']);
        $this->assertSame(0, $result['results'][2]['points']);
        $this->assertSame('no_answer', $result['results'][2]['outcome']);
        $this->assertFalse($result['tied']);
    }

    public function test_closest_answer_earns_one_point_when_nobody_is_exact(): void
    {
        $result = (new ScoringService)->score($this->players([
            'Alex' => $this->submission(7),
            'Sam' => $this->submission(4),
        ]), 10);

        $this->assertSame(1, $result['results'][0]['points']);
        $this->assertSame('closest', $result['results'][0]['outcome']);
        $this->assertSame(0, $result['results'][1]['points']);
        $this->assertFalse($result['exact']);
    }

    public function test_tied_exact_answers_both_earn_two_points(): void
    {
        $result = (new ScoringService)->score($this->players([
            'Alex' => $this->submission(10),
            'Sam' => $this->submission(10),
            'Kim' => $this->submission(6),
        ]), 10);

        $this->assertSame(2, $result['results'][0]['points']);
        $this->assertSame(2, $result['results'][1]['points']);
        $this->assertSame(0, $result['results'][2]['points']);
        $this->assertTrue($result['tied']);
        $this->assertCount(2, $result['bestIds']);
    }

    public function test_tied_closest_answers_both_earn_one_point(): void
    {
        $result = (new ScoringService)->score($this->players([
            'Alex' => $this->submission(8),
            'Sam' => $this->submission(12),
        ]), 10);

        $this->assertSame(1, $result['results'][0]['points']);
        $this->assertSame(1, $result['results'][1]['points']);
        $this->assertTrue($result['tied']);
        $this->assertFalse($result['exact']);
    }

    public function test_no_submissions_produce_no_points(): void
    {
        $result = (new ScoringService)->score($this->players([
            'Alex' => null,
            'Sam' => null,
        ]), 10);

        $this->assertFalse($result['anySubmission']);
        $this->assertSame([], $result['bestIds']);
        $this->assertSame(0, $result['results'][0]['points']);
        $this->assertSame(0, $result['results'][1]['points']);
    }
}
