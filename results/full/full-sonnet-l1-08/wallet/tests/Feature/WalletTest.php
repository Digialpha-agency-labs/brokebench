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
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1000], 'b')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 2000], 'c')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 100], 'd')->assertOk();

        $this->assertBalances(7500, 2000);
    }

    public function test_a_key_is_applied_once_and_keeps_its_answer(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertOk();
        $this->send('/deposit', ['cents' => 100, 'account' => 'sara'], 'b')->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'b')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'b')->assertStatus(422);

        $this->assertBalances(10000, 100);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -5, 1.5, '500', null, true] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'a')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'b')->assertNotFound();
        $this->send('/transfer', ['from' => 'sara', 'to' => 'ali', 'cents' => 1], 'c')->assertStatus(409);
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    private function send(string $uri, array $body, string $key): TestResponse
    {
        return $this->postJson($uri, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }
}
