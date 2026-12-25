<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000]])->assertStatus(200);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function family(array $change = []): TestResponse
    {
        return $this->send('/families', $change + ['family' => 'F-12', 'members' => ['ali', 'sara'], 'cents' => 10000]);
    }

    public function test_members_share_the_limit(): void
    {
        $this->family()->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000])->assertStatus(200);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001])->assertStatus(409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(409);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 20000])->assertStatus(200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 30000, 'sara' => 46000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family()->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 20000])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertStatus(200);
    }

    public function test_a_day_is_a_calendar_day_and_counts_what_was_spent_before(): void
    {
        $this->travelTo('2026-12-22 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 12000])->assertStatus(200);
        $this->family()->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1])->assertStatus(409);

        $this->travelTo('2026-12-23 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(409);
    }

    public function test_a_family_can_be_refused(): void
    {
        $this->family(['members' => []])->assertStatus(400);
        $this->family(['members' => ['ali', 5]])->assertStatus(400);
        $this->family(['cents' => 0])->assertStatus(400);
        $this->family(['cents' => 1.5])->assertStatus(400);
        $this->family(['members' => ['ali', 'nobody']])->assertStatus(404);
        $this->family()->assertStatus(200);
        $this->family(['members' => ['omid']])->assertStatus(409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'ali']])->assertStatus(409);
        $this->family(['family' => 'F-13', 'members' => ['omid']])->assertStatus(200);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 10000];
        $this->send('/families', $body, 'same')->assertStatus(200);
        $this->send('/families', $body, 'same')->assertStatus(200);
        $this->send('/families', ['cents' => 5] + $body, 'same')->assertStatus(422);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family()->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000])->assertStatus(200);
        $this->family()->assertStatus(200);
    }
}
