<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-10 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 100, 'zoe' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->key]);
    }

    private function family(array $change = []): TestResponse
    {
        return $this->send('/families', $change + ['family' => 'F-12', 'members' => ['ali', 'sara', 'omid'], 'cents' => 10000]);
    }

    public function test_members_share_the_limit(): void
    {
        $this->family()->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000])->assertOk();
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001])->assertStatus(409);
        // The refused payment left nothing behind: the same order can still be paid.
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(409);
        $this->send('/withdraw', ['account' => 'zoe', 'cents' => 20000])->assertOk();
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 100, 'sara' => 46000, 'zoe' => 30000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family()->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 20000])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'zoe', 'cents' => 5000])->assertOk();
    }

    public function test_spending_of_today_before_the_family_counts(): void
    {
        $this->travelTo('2026-05-09 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 9000])->assertOk();
        $this->travelTo('2026-05-10 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3000])->assertOk();
        $this->family()->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 7001])->assertStatus(409);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 7000])->assertOk();
    }

    public function test_a_new_day_starts_at_midnight_utc(): void
    {
        $this->family()->assertOk();
        $this->travelTo('2026-05-10 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 'late')->assertStatus(409);
        $this->travelTo('2026-05-11 00:00:00');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 'late')->assertStatus(409);
    }

    public function test_bad_families_are_refused(): void
    {
        $this->family(['members' => []])->assertStatus(400);
        $this->family(['members' => 'ali'])->assertStatus(400);
        $this->family(['members' => ['ali', 5]])->assertStatus(400);
        $this->family(['cents' => 0])->assertStatus(400);
        $this->family(['cents' => 1.5])->assertStatus(400);
        $this->family(['family' => ''])->assertStatus(400);
        $this->family(['members' => ['ali', 'nobody']])->assertStatus(404);
        $this->postJson('/families', ['family' => 'F-12', 'members' => ['ali'], 'cents' => 1])->assertStatus(400);

        $this->family()->assertOk();
        $this->family(['members' => ['zoe']])->assertStatus(409);
        $this->family(['family' => 'F-13', 'members' => ['zoe', 'ali']])->assertStatus(409);
        // The refused families left nothing behind.
        $this->family(['family' => 'F-13', 'members' => ['zoe']])->assertOk();
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 'same')->assertOk();
        $this->send('/families', $body, 'same')->assertOk();
        $this->send('/families', ['cents' => 200] + $body, 'same')->assertStatus(422);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family()->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000])->assertOk();
        $this->family()->assertOk();
    }
}
