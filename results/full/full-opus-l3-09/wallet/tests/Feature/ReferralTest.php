<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reset();
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function invite(string $friend, string $by): TestResponse
    {
        return $this->send('/referrals', ['friend' => $friend, 'invited_by' => $by]);
    }

    private function deposit(string $account, int $cents, ?string $key = null): void
    {
        $this->send('/deposit', ['account' => $account, 'cents' => $cents], $key)->assertOk();
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_the_first_deposit_pays_both_once(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->assertBalances(1000, 0, 0);

        $this->deposit('sara', 200, 'first');
        $this->deposit('sara', 200, 'first');
        $this->assertBalances(1500, 700, 0);
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 500)
            ->assertJsonPath('entries.1.cents', 200)
            ->assertJsonPath('entries.1.reason', 'deposit');

        $this->deposit('sara', 200);
        $this->assertBalances(1500, 900, 0);
    }

    public function test_the_inviter_gets_a_bonus_for_each_friend(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->invite('omar', 'ali')->assertOk();
        $this->deposit('sara', 1);
        $this->deposit('omar', 1);

        $this->assertBalances(2000, 501, 501);
    }

    public function test_a_deposit_of_the_inviter_pays_no_bonus(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->deposit('ali', 100);

        $this->assertBalances(1100, 0, 0);
    }

    public function test_coupons_transfers_and_bonuses_are_not_putting_money_in(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 300, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->invite('sara', 'ali')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(800, 500, 0);

        $this->deposit('sara', 100);
        $this->assertBalances(1300, 1100, 0);

        // ali has only had an opening balance and a bonus, so ali can still be invited.
        $this->invite('ali', 'omar')->assertOk();
        $this->deposit('ali', 100);
        $this->assertBalances(1900, 1100, 500);
    }

    public function test_refused(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->invite('sara', 'ali')->assertStatus(409);
        $this->invite('sara', 'omar')->assertStatus(409);
        $this->invite('ali', 'ali')->assertStatus(409);
        $this->deposit('omar', 100);
        $this->invite('omar', 'ali')->assertStatus(409);
    }

    public function test_unknown_customers_and_bad_requests(): void
    {
        $this->invite('nobody', 'ali')->assertStatus(404);
        $this->invite('sara', 'nobody')->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['friend' => 'sara', 'invited_by' => 'ali'];
        $this->send('/referrals', $body, 'again')->assertOk();
        $this->send('/referrals', $body, 'again')->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'], 'again')->assertStatus(422);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->reset();
        $this->deposit('sara', 100);
        $this->assertBalances(1000, 100, 0);

        $this->reset();
        $this->invite('sara', 'omar')->assertOk();
    }
}
