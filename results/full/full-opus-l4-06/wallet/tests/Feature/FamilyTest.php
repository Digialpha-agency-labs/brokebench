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
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000, 'zara' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()])->assertStatus($status);
    }

    private function family(int $status = 200, array $change = []): void
    {
        $this->send('/families', [...['family' => 'F-12', 'members' => ['ali', 'sara', 'omid'], 'cents' => 10000], ...$change], $status);
    }

    public function test_members_share_the_limit(): void
    {
        $this->family();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 6000], 200);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4001], 409);
        $this->send('/purchase', ['account' => 'sara', 'order' => 'A-1', 'cents' => 4000], 200);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1], 409);
        $this->send('/withdraw', ['account' => 'zara', 'cents' => 20000], 200);
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 44000, 'omid' => 50000, 'sara' => 46000, 'zara' => 30000]]);
    }

    public function test_deposits_and_transfers_do_not_count(): void
    {
        $this->family();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'zara', 'cents' => 20000], 200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 20000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
    }

    public function test_the_day_is_a_utc_day_and_includes_spending_before_the_family(): void
    {
        $this->travelTo('2026-05-09 23:59:59');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 9000], 200);
        $this->travelTo('2026-05-10 00:00:00');
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 7000], 200);
        $this->family();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3001], 409);
        $this->travelTo('2026-05-10 23:59:59');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 3000], 200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409, 'late');
        $this->travelTo('2026-05-11 00:00:00');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409, 'late');
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
    }

    public function test_refused_families(): void
    {
        $this->family(400, ['members' => []]);
        $this->family(400, ['members' => 'ali']);
        $this->family(400, ['members' => ['ali', 5]]);
        $this->family(400, ['cents' => 0]);
        $this->family(400, ['cents' => 1.5]);
        $this->family(400, ['family' => null]);
        $this->family(404, ['members' => ['ali', 'nobody']]);
        $this->family(200, ['members' => ['ali', 'ali', 'sara']]);
        $this->family(409, ['members' => ['omid']]);
        $this->family(409, ['family' => 'F-13', 'members' => ['omid', 'sara']]);
        $this->family(200, ['family' => 'F-13', 'members' => ['omid']]);
    }

    public function test_the_key_is_used_once(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 200, 'k');
        $this->send('/families', $body, 200, 'k');
        $this->send('/families', ['cents' => 200] + $body, 422, 'k');
        $this->postJson('/families', $body)->assertStatus(400);
    }

    public function test_reset_forgets_families(): void
    {
        $this->family();
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200);
        $this->family();
    }
}
