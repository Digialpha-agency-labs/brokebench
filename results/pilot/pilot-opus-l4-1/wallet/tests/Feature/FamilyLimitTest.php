<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyLimitTest extends TestCase
{
    use RefreshDatabase;

    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-10 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000, 'zoe' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'k'.++$this->key])->assertStatus($status);
    }

    private function family(array $change = [], int $status = 200): void
    {
        $this->send('/families', $change + ['family' => 'F-12', 'members' => ['ali', 'sara'], 'cents' => 10000], $status);
    }

    public function test_members_share_the_limit(): void
    {
        $this->family();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000], 200);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001], 409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
        $this->send('/withdraw', ['account' => 'zoe', 'cents' => 20000], 200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 50000, 'sara' => 46000, 'zoe' => 30000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'zoe', 'cents' => 20000], 200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 5000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10001], 409);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
    }

    public function test_spending_before_the_family_counts_and_the_day_ends_at_midnight_utc(): void
    {
        $this->travelTo('2026-05-09 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 9000], 200);
        $this->travelTo('2026-05-10 00:00:00');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 12000], 200);
        $this->family();
        $this->travelTo('2026-05-10 23:59:59');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409);
        $this->travelTo('2026-05-11 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
    }

    public function test_a_family_is_refused(): void
    {
        $this->family(['members' => []], 400);
        $this->family(['members' => 'ali'], 400);
        $this->family(['members' => ['ali', 7]], 400);
        $this->family(['cents' => 0], 400);
        $this->family(['cents' => 1.5], 400);
        $this->family(['members' => ['ali', 'nobody']], 404);
        $this->family();
        $this->family(['members' => ['omid']], 409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'sara']], 409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'omid']]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 200, 'same');
        $this->send('/families', $body, 200, 'same');
        $this->send('/families', ['cents' => 200] + $body, 422, 'same');
    }

    public function test_reset_forgets_families(): void
    {
        $this->family();
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200, 'after-reset');
        $this->family();
    }
}
