<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0]])->assertOk();
    }

    public function test_money_moves_exactly_once(): void
    {
        $body = ['from' => 'ali', 'to' => 'sara', 'cents' => 400];

        $this->send('/transfer', $body, 'a')->assertOk();
        $this->send('/transfer', $body, 'a')->assertOk();

        $this->assertBalances(['ali' => 600, 'sara' => 400]);
    }

    public function test_a_refusal_is_remembered(): void
    {
        $body = ['account' => 'sara', 'cents' => 1];

        $this->send('/withdraw', $body, 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 5], 'b')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(409);

        $this->assertBalances(['ali' => 1000, 'sara' => 5]);
    }

    public function test_a_key_belongs_to_one_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1], 'a')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 2], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 'a')->assertStatus(422);

        $this->assertBalances(['ali' => 1001, 'sara' => 0]);
    }

    public function test_bad_amounts_and_unknown_accounts_are_refused(): void
    {
        foreach ([0, -5, 1.5, '5', null] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        $this->send('/deposit', ['account' => 'Ali', 'cents' => 5], 'x')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 5], 'y')->assertNotFound();

        $this->assertBalances(['ali' => 1000, 'sara' => 0]);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000], 'a')->assertOk();

        $this->assertBalances(['ali' => 1000, 'sara' => 0]);
    }

    public function test_reset_is_off_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => []])->assertNotFound();

        $this->assertBalances(['ali' => 1000, 'sara' => 0]);
    }

    private function send(string $path, array $body, string $key)
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(array $accounts): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => $accounts]);
    }
}
