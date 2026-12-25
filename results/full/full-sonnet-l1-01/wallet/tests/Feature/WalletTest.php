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

    public function test_money_moves(): void
    {
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 500])->assertOk();
        $this->send('/withdraw', 'b', ['account' => 'ali', 'cents' => 200])->assertOk();
        $this->send('/transfer', 'c', ['from' => 'ali', 'to' => 'sara', 'cents' => 300])->assertOk();

        $this->assertBalances(1000, 300);
    }

    public function test_a_repeated_key_moves_money_once(): void
    {
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 500])->assertOk();
        $this->send('/deposit', 'a', ['cents' => 500, 'account' => 'ali'])->assertOk();
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 501])->assertStatus(422);
        $this->send('/withdraw', 'a', ['account' => 'ali', 'cents' => 500])->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $body = ['from' => 'sara', 'to' => 'ali', 'cents' => 100];

        $this->send('/transfer', 'a', $body)->assertStatus(409);
        $this->send('/deposit', 'b', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->send('/transfer', 'a', $body)->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $i => $cents) {
            $this->send('/deposit', "bad-$i", ['account' => 'ali', 'cents' => $cents])->assertStatus(400);
        }

        $this->send('/deposit', 'a', ['account' => 'Ali', 'cents' => 1])->assertNotFound();
        $this->send('/transfer', 'b', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1])->assertNotFound();
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', 'a', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000])->assertOk();

        $this->assertBalances(1000, 0);
    }

    private function send(string $url, string $key, array $body): TestResponse
    {
        return $this->postJson($url, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }
}
