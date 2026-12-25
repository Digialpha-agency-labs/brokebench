<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-10 12:00:00');
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000]])->assertOk();
    }

    private function send(int $status, string $path, array $body, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->key])->assertStatus($status);
    }

    private function family(int $status, array $change = []): void
    {
        $this->send($status, '/families', [...['family' => 'F-12', 'members' => ['ali', 'sara'], 'cents' => 10000], ...$change]);
    }

    public function test_members_share_the_limit_and_earlier_spending_counts(): void
    {
        $this->send(200, '/withdraw', ['account' => 'ali', 'cents' => 4000]);
        $this->family(200);
        $this->send(200, '/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 5000]);
        $this->send(409, '/withdraw', ['account' => 'ali', 'cents' => 1001]);
        $this->send(409, '/purchase', ['account' => 'ali', 'order' => 'A-2', 'cents' => 1001]);
        $this->send(200, '/purchase', ['account' => 'ali', 'order' => 'A-2', 'cents' => 1000]);
        $this->send(409, '/withdraw', ['account' => 'sara', 'cents' => 1]);
        $this->send(200, '/withdraw', ['account' => 'omid', 'cents' => 20000]);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 45000, 'omid' => 30000, 'sara' => 45000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family(200);
        $this->send(200, '/transfer', ['from' => 'ali', 'to' => 'omid', 'cents' => 20000]);
        $this->send(200, '/deposit', ['account' => 'ali', 'cents' => 20000]);
        $this->send(200, '/withdraw', ['account' => 'ali', 'cents' => 10000]);
        $this->send(409, '/withdraw', ['account' => 'ali', 'cents' => 1]);
    }

    public function test_a_new_day_starts_at_midnight_utc(): void
    {
        $this->family(200);
        $this->travelTo('2026-05-10 23:59:59');
        $this->send(200, '/withdraw', ['account' => 'ali', 'cents' => 10000]);
        $this->send(409, '/withdraw', ['account' => 'sara', 'cents' => 1], 'late');
        $this->travelTo('2026-05-11 00:00:00');
        $this->send(409, '/withdraw', ['account' => 'sara', 'cents' => 1], 'late');
        $this->send(200, '/withdraw', ['account' => 'sara', 'cents' => 10000]);
    }

    public function test_refused_families(): void
    {
        $this->family(400, ['members' => []]);
        $this->family(400, ['members' => ['ali', 5]]);
        $this->family(400, ['cents' => 0]);
        $this->family(400, ['cents' => 1.5]);
        $this->family(404, ['members' => ['ali', 'nobody']]);
        $this->family(200);
        $this->family(409, ['members' => ['omid']]);
        $this->family(409, ['family' => 'F-13', 'members' => ['omid', 'sara']]);
        $this->family(200, ['family' => 'F-13', 'members' => ['omid', 'omid']]);
    }

    public function test_the_same_key_makes_the_family_once(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send(200, '/families', $body, 'same');
        $this->send(200, '/families', $body, 'same');
        $this->send(422, '/families', [...$body, 'cents' => 200], 'same');
    }

    public function test_reset_forgets_families(): void
    {
        $this->family(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000]])->assertOk();
        $this->send(200, '/withdraw', ['account' => 'ali', 'cents' => 20000]);
        $this->family(200);
    }
}
