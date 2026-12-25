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
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 100], 'd')->assertOk();

        $this->assertBalances(1000, 300);
    }

    public function test_a_retry_happens_once_and_a_reused_key_is_rejected(): void
    {
        $body = ['account' => 'ali', 'cents' => 500];

        $this->send('/deposit', $body, 'a')->assertOk();
        $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_keeps_its_answer(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', $body, 'a')->assertStatus(409);
        $this->send('/deposit', $body, 'b')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_bad_amounts_and_unknown_accounts_move_nothing(): void
    {
        foreach ([0, -5, 1.5, '500', null] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        foreach (['nobody', 'Ali', 'ali ', null] as $i => $account) {
            $this->send('/deposit', ['account' => $account, 'cents' => 1], "who-$i")->assertNotFound();
        }

        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 't')->assertNotFound();
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }
}
