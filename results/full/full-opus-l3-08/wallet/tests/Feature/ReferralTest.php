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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'test-'.++$this->keys]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_the_first_deposit_pays_both_once(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->assertBalances(1000, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->assertBalances(1500, 700, 0);
        $this->getJson('/accounts/sara')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.1.reason', 'deposit');
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200])->assertStatus(200);
        $this->assertBalances(1500, 900, 0);
    }

    public function test_only_the_deposit_of_the_friend_counts(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 2])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);

        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 10])->assertStatus(200);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 0])->assertStatus(400);
        $this->assertBalances(810, 250, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(1310, 751, 0);
    }

    public function test_a_bonus_does_not_count_as_putting_money_in(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'omar'])->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(2001, 501, 500);
    }

    public function test_refused(): void
    {
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'ali'])->assertStatus(409);

        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'], 'invite')->assertStatus(422);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertStatus(409);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 1])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(409);
        $this->assertBalances(1000, 0, 1);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'ali'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'nobody'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'nobody'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->send('/referrals', ['friend' => 5, 'invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->assertDatabaseCount('referrals', 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(0, 1, 0);
    }
}
