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

    private function send(string $uri, array $body, string $key): TestResponse
    {
        return $this->postJson($uri, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 1300], 'c')->assertOk();

        $this->assertBalances(0, 1300);
    }

    public function test_a_repeated_key_gets_the_same_answer_and_moves_money_once(): void
    {
        $body = ['account' => 'ali', 'cents' => 500];

        $this->send('/deposit', $body, 'a')->assertOk();
        $this->send('/deposit', $body, 'a')->assertOk();
        $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', $body, 'a')->assertStatus(409);
        $this->send('/deposit', $body, 'b')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -1, 1.5, '100', null] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'a')->assertNotFound();
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'b')->assertNotFound();
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 1], 'c')->assertNotFound();
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000], 'a')->assertOk();

        $this->assertBalances(1000, 0);
    }
}
