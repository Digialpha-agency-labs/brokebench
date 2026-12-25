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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 100, 'omar' => 0]])->assertStatus(200);
    }

    private function ask(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function invite(string $friend, string $by): TestResponse
    {
        return $this->ask('/referrals', ['friend' => $friend, 'invited_by' => $by]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_both_get_the_bonus_on_the_first_deposit_only(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->assertBalances(1000, 100, 0);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->assertBalances(1500, 800, 0);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 200])->assertStatus(200);
        $this->assertBalances(1500, 1000, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'bonus for inviting sara');
    }

    public function test_deposits_without_an_invited_friend_are_just_deposits(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->ask('/deposit', ['account' => 'ali', 'cents' => 200])->assertStatus(200);
        $this->ask('/deposit', ['account' => 'omar', 'cents' => 200])->assertStatus(200);
        $this->assertBalances(1200, 100, 200);
    }

    public function test_coupons_and_transfers_do_not_count_as_putting_money_in(): void
    {
        $this->ask('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 10])->assertStatus(200);
        $this->ask('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->ask('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(900, 250, 0);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(1400, 751, 0);
    }

    public function test_receiving_a_bonus_does_not_count_as_putting_money_in(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->invite('ali', 'omar')->assertStatus(200);
        $this->ask('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(2001, 601, 500);
    }

    public function test_refused_invitations(): void
    {
        $this->invite('ali', 'ali')->assertStatus(409);
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->invite('sara', 'ali')->assertStatus(409);
        $this->invite('sara', 'omar')->assertStatus(409);
        $this->ask('/deposit', ['account' => 'omar', 'cents' => 10])->assertStatus(200);
        $this->invite('omar', 'ali')->assertStatus(409);
        $this->ask('/deposit', ['account' => 'omar', 'cents' => 10])->assertStatus(200);
        $this->assertBalances(1000, 100, 20);
    }

    public function test_a_refused_deposit_does_not_use_up_the_bonus(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 0])->assertStatus(400);
        $this->assertBalances(1000, 100, 0);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(1500, 601, 0);
    }

    public function test_unknown_and_wrong_requests(): void
    {
        $this->invite('nobody', 'ali')->assertStatus(404);
        $this->invite('sara', 'nobody')->assertStatus(404);
        $this->invite('nobody', 'nobody')->assertStatus(404);
        $this->ask('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->ask('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->ask('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'again')->assertStatus(200);
        $this->ask('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'again')->assertStatus(200);
        $this->ask('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'], 'again')->assertStatus(422);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->invite('sara', 'ali')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 10])->assertStatus(200);
        $this->assertBalances(0, 10, 0);
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->invite('sara', 'omar')->assertStatus(200);
    }
}
