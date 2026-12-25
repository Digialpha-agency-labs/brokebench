<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 100, 'zoe' => 50000]])->assertStatus(200);
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()])->assertStatus($status);
    }

    private function family(array $change = [], int $status = 200): void
    {
        $this->send('/families', $change + ['family' => 'F-12', 'members' => ['ali', 'sara', 'omid'], 'cents' => 10000], $status);
    }

    public function test_members_share_the_limit_and_earlier_spending_counts(): void
    {
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 4000], 200);
        $this->family();
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 6001], 409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 6000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
        $this->send('/withdraw', ['account' => 'zoe', 'cents' => 20000], 200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 46000, 'omid' => 100, 'sara' => 44000, 'zoe' => 30000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 20000], 200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 1], 200);
    }

    public function test_a_new_day_starts_at_midnight_utc(): void
    {
        $this->family();
        $this->travelTo('2026-12-22 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409, 'late');
        $this->travelTo('2026-12-23 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409, 'late');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
    }

    public function test_the_balance_still_counts(): void
    {
        $this->family();
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 101], 409);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 100], 200);
    }

    public function test_families_that_are_refused(): void
    {
        $this->family(['members' => []], 400);
        $this->family(['members' => 'ali'], 400);
        $this->family(['members' => [1]], 400);
        $this->family(['family' => ''], 400);
        $this->family(['cents' => 0], 400);
        $this->family(['cents' => 1.5], 400);
        $this->family(['members' => ['ali', 'nobody']], 404);
        $this->family(['members' => ['ali', 'ali']]);
        $this->family(['members' => ['zoe']], 409);
        $this->family(['family' => 'F-13', 'members' => ['zoe', 'ali']], 409);
        $this->family(['family' => 'F-13', 'members' => ['zoe']]);
    }

    public function test_the_same_key_makes_one_family_and_reset_forgets_it(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 200, 'k');
        $this->send('/families', $body, 200, 'k');
        $this->send('/families', ['cents' => 200] + $body, 422, 'k');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200);
        $this->send('/families', $body, 200, 'k');
    }
}
