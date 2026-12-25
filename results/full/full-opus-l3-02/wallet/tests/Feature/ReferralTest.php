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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'test-'.++$this->keys]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omar' => $omar]]);
    }

    public function test_both_get_the_bonus_with_the_first_deposit_only(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->assertBalances(1000, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertOk();
        $this->assertBalances(1500, 700, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->assertBalances(1600, 900, 0);
    }

    public function test_a_refused_deposit_does_not_use_up_the_bonus(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 0])->assertStatus(400);
        $this->assertBalances(1000, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertOk();
        $this->assertBalances(1500, 501, 0);
    }

    public function test_coupons_transfers_and_bonuses_are_not_putting_money_in(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(800, 250, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertOk();
        $this->assertBalances(1300, 760, 0);

        // Ali has a bonus now but never put money in, so ali can still be invited.
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'omar'])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 10])->assertOk();
        $this->assertBalances(1810, 760, 500);
    }

    public function test_what_is_refused(): void
    {
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'ali'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'nobody'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 10])->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(409);

        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'], 'invite')->assertStatus(422);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertStatus(409);

        $this->assertBalances(1000, 0, 10);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 10])->assertOk();
        $this->assertBalances(0, 10, 0);
    }
}
