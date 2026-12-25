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

    public function test_a_refusal_is_repeated_even_after_money_arrives(): void
    {
        $withdrawal = ['account' => 'sara', 'cents' => 100];

        $this->send('/withdraw', $withdrawal, 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertOk();
        $this->send('/withdraw', $withdrawal, 'a')->assertStatus(409);

        $this->assertBalances(1000, 100);
    }

    public function test_a_key_cannot_be_reused_for_another_request(): void
    {
        $body = ['account' => 'ali', 'cents' => 100];

        $this->send('/deposit', $body, 'a')->assertOk();
        $this->send('/withdraw', $body, 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 101], 'a')->assertStatus(422);

        $this->assertBalances(1100, 0);
    }

    public function test_bad_amounts_and_unknown_accounts_move_nothing(): void
    {
        foreach ([0, -5, 1.5, '5', null, true] as $i => $cents) {
            $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], "bad-$i")->assertStatus(400);
        }

        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'a')->assertNotFound();
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 1], 'b')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'c')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'cents' => 1], 'd')->assertNotFound();

        $this->assertBalances(1000, 0);
    }

    public function test_sending_to_yourself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 1000], 'a')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 1001], 'b')->assertStatus(409);

        $this->assertBalances(1000, 0);
    }

    public function test_opening_an_account_never_touches_an_existing_balance(): void
    {
        $this->artisan('wallet:open', ['name' => 'ali'])->assertSuccessful();
        $this->artisan('wallet:open', ['name' => 'omar'])->assertSuccessful();

        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]]);
    }

    public function test_reset_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => ['ali' => 999999]])->assertForbidden();

        $this->assertBalances(1000, 0);
    }
}
