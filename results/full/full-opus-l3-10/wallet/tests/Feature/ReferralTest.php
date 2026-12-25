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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omar' => $omar]]);
    }

    public function test_the_first_deposit_brings_both_a_bonus_once(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->assertBalances(1000, 0, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 200], 'first')->assertOk();
        $this->assertBalances(1500, 700, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'bonus for inviting sara');

        $this->send('/deposit', ['account' => 'sara', 'cents' => 200])->assertOk();
        $this->assertBalances(1500, 900, 0);
    }

    public function test_only_deposits_of_the_friend_count(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 50, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();

        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 100])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 0])->assertStatus(400);
        $this->assertBalances(900, 250, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(1400, 850, 0);
    }

    public function test_a_bonus_is_not_a_deposit(): void
    {
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'omar'])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(1500, 600, 0);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->assertBalances(2100, 600, 500);
    }

    public function test_refused_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertStatus(409);
        $this->send('/referrals', ['friend' => 'ali', 'invited_by' => 'ali'])->assertStatus(409);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 100])->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'])->assertStatus(409);
        $this->assertBalances(1000, 0, 100);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->send('/referrals', ['friend' => 'nobody', 'invited_by' => 'ali'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'nobody'])->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'], 'invite')->assertOk();
        $this->send('/referrals', ['friend' => 'omar', 'invited_by' => 'ali'], 'invite')->assertStatus(422);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(0, 100, 0);

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertOk();
    }
}
