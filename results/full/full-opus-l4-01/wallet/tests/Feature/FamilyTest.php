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
        $this->travelTo('2026-05-10 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000, 'zoe' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()])->assertStatus($status);
    }

    private function family(array $change = [], int $status = 200, ?string $key = null): void
    {
        $this->send('/families', [...['family' => 'F-12', 'members' => ['ali', 'sara', 'omid'], 'cents' => 10000], ...$change], $status, $key);
    }

    public function test_the_family_shares_one_limit(): void
    {
        $this->family();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000], 200);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001], 409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000], 200);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1], 409);
        $this->send('/withdraw', ['account' => 'zoe', 'cents' => 20000], 200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 50000, 'sara' => 46000, 'zoe' => 30000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'zoe', 'cents' => 20000], 200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 5000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
    }

    public function test_spending_before_the_family_counts_only_for_its_own_day(): void
    {
        $this->travelTo('2026-05-09 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 9000], 200);
        $this->travelTo('2026-05-10 00:00:00');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 7000], 200);
        $this->family();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3001], 409);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3000], 200);
        $this->travelTo('2026-05-10 23:59:59');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409);
        $this->travelTo('2026-05-11 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
    }

    public function test_families_that_are_refused(): void
    {
        $this->family(['members' => []], 400);
        $this->family(['members' => 'ali'], 400);
        $this->family(['members' => ['ali', 5]], 400);
        $this->family(['cents' => 0], 400);
        $this->family(['cents' => 1.5], 400);
        $this->family(['family' => null], 400);
        $this->family(['members' => ['ali', 'nobody']], 404);
        $this->family(key: 'first');
        $this->family(key: 'first');
        $this->family(['cents' => 5], 422, 'first');
        $this->family(['members' => ['zoe']], 409);
        $this->family(['family' => 'F-13', 'members' => ['zoe', 'ali']], 409);
        $this->family(['family' => 'F-13', 'members' => ['zoe', 'zoe']]);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family();
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200);
        $this->family();
    }
}
