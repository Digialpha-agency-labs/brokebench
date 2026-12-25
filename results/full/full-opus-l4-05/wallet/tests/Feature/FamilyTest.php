<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00', 'UTC'));
        $this->reset();
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 50000, 'sara' => 50000, 'omid' => 50000, 'zoe' => 50000]])->assertOk();
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'k'.++$this->key])->assertStatus($status);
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

    public function test_spending_before_the_family_counts(): void
    {
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 12000], 200);
        $this->family();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409);
    }

    public function test_a_new_day_starts_at_midnight_utc(): void
    {
        $this->family();
        $this->travelTo(Carbon::parse('2026-12-22 23:59:59', 'UTC'));
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 409);
        $this->travelTo(Carbon::parse('2026-12-23 00:00:00', 'UTC'));
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 10000], 200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 409);
    }

    public function test_refusals(): void
    {
        $this->family(400, ['members' => []]);
        $this->family(400, ['members' => 'ali']);
        $this->family(400, ['members' => ['ali', 5]]);
        $this->family(400, ['family' => null]);
        foreach ([0, -1, 1.5, '100', null] as $cents) {
            $this->family(400, ['cents' => $cents]);
        }
        $this->family(404, ['members' => ['ali', 'nobody']]);
        $this->family(200, ['members' => ['ali', 'ali']]);
        $this->family(409, ['members' => ['sara']]);
        $this->family(409, ['family' => 'F-13', 'members' => ['sara', 'ali']]);
        $this->family(200, ['family' => 'F-13', 'members' => ['sara']]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['family' => 'F-12', 'members' => ['ali'], 'cents' => 100];
        $this->send('/families', $body, 200, 'same');
        $this->send('/families', $body, 200, 'same');
        $this->send('/families', [...$body, 'cents' => 200], 422, 'same');
    }

    public function test_reset_forgets_families(): void
    {
        $this->family();
        $this->reset();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 20000], 200);
        $this->family();
    }
}
