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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 100, 'omar' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function invite(string $friend, string $by): TestResponse
    {
        return $this->send('/referrals', ['friend' => $friend, 'invited_by' => $by]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omar' => $omar]]);
    }

    public function test_only_the_first_deposit_pays_both_a_bonus(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->assertBalances(1000, 100, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 50], 'first')->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 50], 'first')->assertOk();
        $this->assertBalances(1500, 650, 0);
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 500)
            ->assertJsonPath('entries.0.reason', 'bonus, invited by ali')
            ->assertJsonPath('entries.1.cents', 50)
            ->assertJsonPath('entries.1.reason', 'deposit');
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.reason', 'bonus for inviting sara');

        $this->send('/deposit', ['account' => 'sara', 'cents' => 50])->assertOk();
        $this->assertBalances(1500, 700, 0);
    }

    public function test_the_inviter_gets_a_bonus_for_each_friend_but_not_for_own_deposits(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->invite('omar', 'ali')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 10])->assertOk();
        $this->assertBalances(1010, 100, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertOk();
        $this->send('/deposit', ['account' => 'omar', 'cents' => 10])->assertOk();
        $this->assertBalances(2010, 610, 510);
    }

    public function test_coupons_transfers_and_bonuses_are_not_deposits(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 5, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 5])->assertOk();
        $this->invite('sara', 'ali')->assertOk();
        $this->send('/coupons', ['code' => 'SUMMER', 'cents' => 5, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SUMMER', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 5])->assertOk();
        $this->assertBalances(990, 120, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertOk();
        $this->assertBalances(1490, 630, 0);

        // ali has a bonus but never put money in, so ali can still be invited.
        $this->invite('ali', 'omar')->assertOk();
    }

    public function test_refused_referrals(): void
    {
        $this->invite('sara', 'sara')->assertStatus(409);
        $this->invite('sara', 'ali')->assertOk();
        $this->invite('sara', 'ali')->assertStatus(409);
        $this->invite('sara', 'omar')->assertStatus(409);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 10])->assertOk();
        $this->invite('omar', 'ali')->assertStatus(409);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 10])->assertOk();
        $this->assertBalances(1000, 100, 20);
    }

    public function test_unknown_customers_and_bad_requests(): void
    {
        $this->invite('nobody', 'ali')->assertNotFound();
        $this->invite('sara', 'nobody')->assertNotFound();
        $this->invite('', 'ali')->assertStatus(400);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);

        $this->send('/deposit', ['account' => 'nobody', 'cents' => 10])->assertNotFound();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 0])->assertStatus(400);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $body = ['friend' => 'sara', 'invited_by' => 'ali'];
        $this->send('/referrals', $body, 'invite')->assertOk();
        $this->send('/referrals', $body, 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'], 'invite')->assertStatus(422);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertOk();
        $this->assertBalances(0, 10, 0);

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();
        $this->invite('sara', 'omar')->assertOk();
    }
}
