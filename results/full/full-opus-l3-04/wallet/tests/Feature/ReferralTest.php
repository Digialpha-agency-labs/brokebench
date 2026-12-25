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

    public function test_both_get_the_bonus_with_the_first_deposit_only(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->assertBalances(['ali' => 1000, 'omar' => 0, 'sara' => 0]);

        $this->deposit('sara', 200, 'first')->assertStatus(200);
        $this->deposit('sara', 200, 'first')->assertStatus(200);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 700]);
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'invited by ali')
            ->assertJsonPath('entries.1.cents', 200)->assertJsonPath('entries.1.reason', 'deposit');
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'invited sara');

        $this->deposit('sara', 200)->assertStatus(200);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 900]);
    }

    public function test_one_customer_can_invite_many_friends(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->invite('omar', 'ali')->assertStatus(200);
        $this->deposit('sara', 100)->assertStatus(200);
        $this->deposit('omar', 100)->assertStatus(200);
        $this->assertBalances(['ali' => 2000, 'omar' => 600, 'sara' => 600]);
    }

    public function test_deposits_of_others_and_refused_deposits_pay_no_bonus(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->deposit('ali', 100)->assertStatus(200);
        $this->deposit('sara', 0)->assertStatus(400);
        $this->assertBalances(['ali' => 1100, 'omar' => 0, 'sara' => 0]);
        $this->deposit('sara', 100)->assertStatus(200);
        $this->assertBalances(['ali' => 1600, 'omar' => 0, 'sara' => 600]);
    }

    public function test_opening_balances_coupons_and_transfers_are_not_deposits(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 5])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 50])->assertStatus(200);
        $this->invite('ali', 'omar')->assertStatus(200);
        $this->invite('sara', 'omar')->assertStatus(200);

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(['ali' => 900, 'omar' => 0, 'sara' => 200]);

        $this->deposit('sara', 100)->assertStatus(200);
        $this->assertBalances(['ali' => 900, 'omar' => 500, 'sara' => 800]);
    }

    public function test_refusals(): void
    {
        $this->invite('sara', 'sara')->assertStatus(409);
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->invite('sara', 'ali')->assertStatus(409);
        $this->invite('sara', 'omar')->assertStatus(409);

        $this->deposit('omar', 100)->assertStatus(200);
        $this->invite('omar', 'ali')->assertStatus(409);
        $this->deposit('omar', 100)->assertStatus(200);
        $this->assertBalances(['ali' => 1000, 'omar' => 200, 'sara' => 0]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->invite('sara', 'ali', 'key')->assertStatus(200);
        $this->deposit('sara', 100)->assertStatus(200);
        $this->invite('sara', 'ali', 'key')->assertStatus(200);
        $this->invite('sara', 'omar', 'key')->assertStatus(422);
        $this->assertDatabaseCount('referrals', 1);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->invite('nobody', 'ali')->assertStatus(404);
        $this->invite('sara', 'nobody')->assertStatus(404);
        $this->invite('nobody', 'nobody')->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->send('/referrals', ['friend' => 5, 'invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->reset();
        $this->deposit('sara', 100)->assertStatus(200);
        $this->assertBalances(['ali' => 1000, 'omar' => 0, 'sara' => 100]);

        $this->reset();
        $this->invite('sara', 'ali')->assertStatus(200);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function invite(string $friend, string $by, ?string $key = null): TestResponse
    {
        return $this->send('/referrals', ['friend' => $friend, 'invited_by' => $by], $key);
    }

    private function deposit(string $account, int $cents, ?string $key = null): TestResponse
    {
        return $this->send('/deposit', ['account' => $account, 'cents' => $cents], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'auto-'.++$this->keys]);
    }

    private function assertBalances(array $accounts): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $accounts]);
    }
}
