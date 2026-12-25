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

    public function test_money_moves_exactly_once_per_key(): void
    {
        $body = ['from' => 'ali', 'to' => 'sara', 'cents' => 400];

        $this->send('/transfer', $body, 'k1')->assertOk();
        $this->send('/transfer', $body, 'k1')->assertOk();
        $this->send('/transfer', ['cents' => 1] + $body, 'k1')->assertStatus(422);

        $this->assertBalances(['ali' => 600, 'sara' => 400]);
    }

    public function test_deposit_and_withdraw(): void
    {
        $this->send('/deposit', ['account' => 'sara', 'cents' => 500], 'k1')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1000], 'k2')->assertOk();

        $this->assertBalances(['ali' => 0, 'sara' => 500]);
    }

    public function test_a_refusal_is_remembered(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', $body, 'k1')->assertStatus(409);
        $this->send('/deposit', $body, 'k2')->assertOk();
        $this->send('/withdraw', $body, 'k1')->assertStatus(409);

        $this->assertBalances(['ali' => 1000, 'sara' => 100]);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -5, 1.5, '5', null] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad$i")->assertStatus(400);
        }

        $this->send('/deposit', ['account' => 'Ali', 'cents' => 5], 'k1')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 5], 'k2')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 5], 'k3')->assertOk();
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 5])->assertStatus(400);

        $this->assertBalances(['ali' => 1000, 'sara' => 0]);
    }

    private function send(string $url, array $body, string $key): TestResponse
    {
        return $this->postJson($url, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(array $accounts): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => $accounts]);
    }
}
