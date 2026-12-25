<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0]])->assertOk();
    }

    private function send(string $path, array $body, string $key): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertOk();

        $this->assertBalances(1000, 300);
    }

    public function test_a_repeated_request_happens_once(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertOk();

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $withdrawal = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', $withdrawal, 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertOk();
        $this->send('/withdraw', $withdrawal, 'a')->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_a_key_cannot_be_reused_for_another_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        $this->send('/deposit', ['account' => 'ali', 'cents' => PHP_INT_MAX], 'huge')->assertStatus(400);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'case')->assertStatus(404);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'to')->assertStatus(404);
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000], 'a')->assertOk();

        $this->assertBalances(1000, 0);
    }
}
