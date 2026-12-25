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

    private function send(string $path, string $key, array $body): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 500])->assertOk();
        $this->send('/withdraw', 'b', ['account' => 'ali', 'cents' => 200])->assertOk();
        $this->send('/transfer', 'c', ['from' => 'ali', 'to' => 'sara', 'cents' => 300])->assertOk();
        $this->send('/transfer', 'd', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000])->assertOk();

        $this->assertBalances(1000, 300);
    }

    public function test_a_repeated_key_counts_once(): void
    {
        $body = ['account' => 'ali', 'cents' => 500];

        $this->send('/deposit', 'a', $body)->assertOk();
        $this->send('/deposit', 'a', $body)->assertOk();
        $this->send('/withdraw', 'a', $body)->assertStatus(422);
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 501])->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', 'a', $body)->assertStatus(409);
        $this->send('/deposit', 'b', $body)->assertOk();
        $this->send('/withdraw', 'a', $body)->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -5, 1.5, '500', null] as $i => $cents) {
            $this->send('/deposit', "amount-$i", ['account' => 'ali', 'cents' => $cents])->assertStatus(400);
        }

        $this->send('/transfer', 'x', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1])->assertStatus(404);
        $this->send('/deposit', 'y', ['account' => 'Ali', 'cents' => 1])->assertStatus(404);
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }
}
