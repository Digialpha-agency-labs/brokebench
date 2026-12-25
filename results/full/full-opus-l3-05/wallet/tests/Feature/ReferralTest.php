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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertBalances(int $ali, int $omar, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_the_first_deposit_brings_both_the_bonus_once(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->assertBalances(1000, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'first')->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'first')->assertOk();
        $this->assertBalances(1500, 0, 600);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(1500, 0, 700);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'bonus for inviting sara');
    }

    public function test_other_money_does_not_count_as_a_deposit(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();

        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(800, 0, 250);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(1300, 0, 850);
    }

    public function test_the_bonus_of_the_inviter_is_not_a_deposit(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'omar'])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(1500, 0, 600);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->assertBalances(2100, 500, 600);
    }

    public function test_refusals(): void
    {
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'ali'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'nobody'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 100])->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(409);

        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'], 'invite')->assertStatus(422);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertStatus(409);

        $this->assertBalances(1000, 100, 0);
    }

    public function test_reset_forgets_the_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'omar' => 0, 'sara' => 0]])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(0, 0, 100);
        $this->assertDatabaseCount('referrals', 0);
    }
}
