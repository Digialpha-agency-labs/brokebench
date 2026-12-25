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
        $this->resetWallet();
    }

    private function resetWallet(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000, 'zoe' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()])->assertStatus($status);
    }

    private function family(array $change = [], int $status = 200, ?string $key = null): void
    {
        $this->send('/families', [...['family' => 'F-12', 'members' => ['ali', 'sara'], 'cents' => 10000], ...$change], $status, $key);
    }

    public function test_members_share_the_limit_and_others_have_none(): void
    {
        $this->family();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000], 200);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001], 409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
        $this->send('/withdraw', ['account' => 'zoe', 'cents' => 20000], 200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 50000, 'sara' => 46000, 'zoe' => 30000]]);
    }

    public function test_spending_before_the_family_counts_but_deposits_and_transfers_do_not(): void
    {
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 7000], 200);
        $this->family();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 5000], 200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'zoe', 'cents' => 20000], 200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3001], 409);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3000], 200);
    }

    public function test_the_limit_starts_again_at_midnight_utc(): void
    {
        $this->family();
        $this->travelTo('2026-05-10 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409);
        $this->travelTo('2026-05-11 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
    }

    public function test_bad_families_are_refused_and_leave_nothing_behind(): void
    {
        foreach ([[], null, 'ali', ['x' => 'ali'], [1]] as $members) {
            $this->family(['members' => $members], 400);
        }
        foreach ([0, -1, 1.5, '100', null] as $cents) {
            $this->family(['cents' => $cents], 400);
        }
        $this->family(['family' => null], 400);
        $this->family(['members' => ['ali', 'nobody']], 404);

        $this->family(key: 'k1');
        $this->family(key: 'k1');
        $this->family(['cents' => 1], 422, 'k1');
        $this->family(['members' => ['omid']], 409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'ali']], 409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'omid']]);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family();
        $this->resetWallet();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200);
        $this->family();
    }
}
