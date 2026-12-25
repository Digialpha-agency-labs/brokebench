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

        $this->assertBalances(1000, 300);
    }

    public function test_a_key_works_once(): void
    {
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 500])->assertOk();
        $this->send('/deposit', 'a', ['cents' => 500, 'account' => 'ali'])->assertOk();
        $this->send('/deposit', 'a', ['account' => 'ali', 'cents' => 501])->assertStatus(422);
        $this->send('/withdraw', 'a', ['account' => 'ali', 'cents' => 500])->assertStatus(422);

        $this->assertBalances(1500, 0);
    }

    public function test_a_refusal_is_repeated_even_if_money_arrives_later(): void
    {
        $withdrawal = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', 'a', $withdrawal)->assertStatus(409);
        $this->send('/deposit', 'b', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->send('/withdraw', 'a', $withdrawal)->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_bad_requests_move_nothing(): void
    {
        foreach ([0, -1, 1.5, '100', null] as $i => $cents) {
            $this->send('/deposit', "bad-$i", ['account' => 'ali', 'cents' => $cents])->assertStatus(400);
        }

        $this->send('/transfer', 'a', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1])->assertNotFound();
        $this->send('/deposit', 'b', ['account' => ' ali', 'cents' => 1])->assertNotFound();
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(1000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', 'a', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000])->assertOk();

        $this->assertBalances(1000, 0);
    }
}
