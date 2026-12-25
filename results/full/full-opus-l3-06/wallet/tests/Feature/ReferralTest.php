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

    public function test_the_first_deposit_pays_both_once(): void
    {
        $this->refer('sara', 'ali')->assertStatus(200);
        $this->assertBalances(['ali' => 1000, 'omar' => 0, 'sara' => 0]);

        $this->deposit('sara', 200)->assertStatus(200);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 700]);
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'invited by ali')
            ->assertJsonPath('entries.1.cents', 200)->assertJsonPath('entries.1.reason', 'deposit');
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'invited sara');

        $this->deposit('sara', 200)->assertStatus(200);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 900]);
    }

    public function test_an_inviter_gets_the_bonus_for_each_friend(): void
    {
        $this->refer('sara', 'ali')->assertStatus(200);
        $this->refer('omar', 'ali')->assertStatus(200);
        $this->deposit('sara', 100);
        $this->deposit('omar', 100);

        $this->assertBalances(['ali' => 2000, 'omar' => 600, 'sara' => 600]);
    }

    public function test_a_deposit_of_the_inviter_pays_no_bonus(): void
    {
        $this->refer('sara', 'ali');
        $this->deposit('ali', 100);

        $this->assertBalances(['ali' => 1100, 'omar' => 0, 'sara' => 0]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->refer('sara', 'ali', 'refer')->assertStatus(200);
        $this->refer('sara', 'ali', 'refer')->assertStatus(200);
        $this->refer('omar', 'ali', 'refer')->assertStatus(422);
        $this->deposit('sara', 100, 'deposit')->assertStatus(200);
        $this->deposit('sara', 100, 'deposit')->assertStatus(200);

        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 600]);
    }

    public function test_a_friend_is_invited_once(): void
    {
        $this->refer('sara', 'ali')->assertStatus(200);
        $this->refer('sara', 'ali')->assertStatus(409);
        $this->refer('sara', 'omar')->assertStatus(409);
        $this->deposit('sara', 100);

        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 600]);
    }

    public function test_refused_after_a_deposit_or_for_the_same_person(): void
    {
        $this->deposit('sara', 100);
        $this->refer('sara', 'ali')->assertStatus(409);
        $this->refer('ali', 'ali')->assertStatus(409);
    }

    public function test_coupons_and_transfers_are_not_deposits(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 10])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->refer('sara', 'ali')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(['ali' => 800, 'omar' => 0, 'sara' => 250]);

        $this->deposit('sara', 100);
        $this->assertBalances(['ali' => 1300, 'omar' => 0, 'sara' => 850]);
    }

    public function test_receiving_a_bonus_is_not_a_deposit(): void
    {
        $this->refer('sara', 'ali');
        $this->deposit('sara', 100);

        $this->refer('ali', 'omar')->assertStatus(200);
    }

    public function test_unknown_customers_and_bad_requests(): void
    {
        $this->refer('nobody', 'ali')->assertStatus(404);
        $this->refer('sara', 'nobody')->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
        $this->deposit('nobody', 100)->assertStatus(404);
        $this->deposit('sara', 0)->assertStatus(400);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->refer('sara', 'ali');
        $this->reset();
        $this->deposit('sara', 100);
        $this->assertBalances(['ali' => 1000, 'omar' => 0, 'sara' => 100]);

        $this->reset();
        $this->refer('sara', 'ali')->assertStatus(200);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function refer(string $friend, string $invitedBy, ?string $key = null): TestResponse
    {
        return $this->send('/referrals', ['friend' => $friend, 'invited_by' => $invitedBy], $key);
    }

    private function deposit(string $account, int $cents, ?string $key = null): TestResponse
    {
        return $this->send('/deposit', ['account' => $account, 'cents' => $cents], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertBalances(array $balances): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $balances]);
    }
}
