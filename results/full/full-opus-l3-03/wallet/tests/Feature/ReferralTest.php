<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_only_the_first_deposit_of_the_friend_pays_both_a_bonus(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->assertBalances(1000, 0, 0);

        // The inviter's own deposit pays nothing.
        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(1100, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertStatus(200);
        $this->assertBalances(1600, 700, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200])->assertStatus(200);
        $this->assertBalances(1600, 900, 0);

        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'bonus for inviting sara');
        $this->getJson('/accounts/sara')->assertJsonPath('entries.1.cents', 500)->assertJsonPath('entries.1.reason', 'bonus, invited by ali');
    }

    public function test_coupons_transfers_and_bonuses_are_not_deposits(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 1])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(800, 250, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertStatus(200);
        $this->assertBalances(1300, 760, 0);

        // Ali has a bonus by now, but has never put money in.
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'omar'])->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 10])->assertStatus(200);
        $this->assertBalances(1810, 760, 500);
    }

    public function test_refused_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'ali'])->assertStatus(409);

        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertStatus(409);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 100])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(1000, 0, 200);
    }

    public function test_bad_and_unknown_requests(): void
    {
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'ali'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'nobody'])->assertStatus(404);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'], 'invite')->assertStatus(422);
    }

    public function test_reset_forgets_referrals_and_deposits(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100])->assertStatus(200);

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertStatus(200);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(0, 100, 0);
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(200);
    }
}
