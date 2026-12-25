<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function family(array $change = []): TestResponse
    {
        return $this->send('/families', [...['family' => 'F-12', 'members' => ['ali', 'sara'], 'cents' => 10000], ...$change]);
    }

    public function test_members_share_the_limit_and_earlier_spending_counts(): void
    {
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 4000])->assertOk();
        $this->family()->assertOk();
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 6001])->assertStatus(409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 6000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(409);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 20000])->assertOk();
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 46000, 'omid' => 30000, 'sara' => 44000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family()->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omid', 'cents' => 20000])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(409);
    }

    public function test_a_new_day_starts_at_midnight_utc(): void
    {
        $this->family()->assertOk();
        $this->travelTo('2026-12-22 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000])->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1])->assertStatus(409);
        $this->travelTo('2026-12-23 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000])->assertOk();
    }

    public function test_refusals(): void
    {
        foreach ([['members' => []], ['members' => 'ali'], ['members' => [1]], ['cents' => 0], ['cents' => 1.5], ['family' => '']] as $bad) {
            $this->family($bad)->assertStatus(400);
        }
        $this->family(['members' => ['ali', 'nobody']])->assertStatus(404);
        $this->family()->assertOk();
        $this->family(['members' => ['omid']])->assertStatus(409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'ali']])->assertStatus(409);
        $this->family(['family' => 'F-13', 'members' => ['omid', 'omid']])->assertOk();
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 'k1')->assertOk();
        $this->send('/families', $body, 'k1')->assertOk();
        $this->send('/families', [...$body, 'cents' => 200], 'k1')->assertStatus(422);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family()->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 0]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000])->assertOk();
        $this->family()->assertOk();
    }
}
