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

        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
    }

    public function test_money_moves(): void
    {
        $this->send('a', '/deposit', ['account' => 'ali', 'cents' => 500])->assertOk();
        $this->send('b', '/withdraw', ['account' => 'ali', 'cents' => 1000])->assertOk();
        $this->send('c', '/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 500])->assertOk();

        $this->assertBalances(9000, 500);
    }

    public function test_a_repeated_key_moves_money_once(): void
    {
        $body = ['account' => 'ali', 'cents' => 500];

        $this->send('a', '/deposit', $body)->assertOk();
        $this->send('a', '/deposit', $body)->assertOk();
        $this->send('a', '/withdraw', $body)->assertStatus(422);
        $this->send('a', '/deposit', ['account' => 'ali', 'cents' => 501])->assertStatus(422);

        $this->assertBalances(10500, 0);
    }

    public function test_a_refusal_keeps_its_answer(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->send('a', '/withdraw', $body)->assertStatus(409);
        $this->send('b', '/deposit', $body)->assertOk();
        $this->send('a', '/withdraw', $body)->assertStatus(409);

        $this->assertBalances(10000, 100);
    }

    public function test_bad_amounts_and_unknown_accounts_are_refused(): void
    {
        foreach ([0, -5, 1.5, '500', null] as $i => $cents) {
            $this->send("bad-$i", '/deposit', ['account' => 'ali', 'cents' => $cents])->assertStatus(400);
        }

        foreach (['nobody', 'Ali', 'ali '] as $i => $name) {
            $this->send("who-$i", '/deposit', ['account' => $name, 'cents' => 5])->assertStatus(404);
        }

        $this->send('t', '/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 5])->assertStatus(404);

        $this->assertBalances(10000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('a', '/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500])->assertOk();

        $this->assertBalances(10000, 0);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function send(string $key, string $url, array $body): TestResponse
    {
        return $this->postJson($url, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }
}
