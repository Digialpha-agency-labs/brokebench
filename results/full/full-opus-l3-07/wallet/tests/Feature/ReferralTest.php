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

    private function invite(string $friend, string $by, ?string $key = null): TestResponse
    {
        return $this->send('/referrals', ['friend' => $friend, 'invited_by' => $by], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omar' => $omar]]);
    }

    public function test_the_first_deposit_pays_both_once(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->assertBalances(1000, 100, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 50], 'first')->assertOk();
        $this->send('/deposit', ['account' => 'sara', 'cents' => 50], 'first')->assertOk();
        $this->assertBalances(1500, 650, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 50])->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 50])->assertOk();
        $this->assertBalances(1550, 700, 0);
    }

    public function test_coupons_transfers_and_bonuses_are_not_deposits(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 10, 'uses' => 5])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10])->assertOk();
        $this->invite('sara', 'ali')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10])->assertOk();
        $this->assertBalances(980, 130, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertOk();
        $this->assertBalances(1480, 631, 0);

        // Ali has a bonus but has never put money in, so ali can still be invited.
        $this->invite('ali', 'omar')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1])->assertOk();
        $this->assertBalances(1981, 631, 500);
    }

    public function test_refusals(): void
    {
        $this->invite('ali', 'ali')->assertStatus(409);
        $this->invite('nobody', 'ali')->assertStatus(404);
        $this->invite('sara', 'nobody')->assertStatus(404);
        $this->send('/referrals', ['friend' => 'sara'])->assertStatus(400);
        $this->send('/referrals', ['invited_by' => 'ali'])->assertStatus(400);
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(400);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 1])->assertOk();
        $this->invite('omar', 'ali')->assertStatus(409);

        $this->invite('sara', 'ali', 'invite')->assertOk();
        $this->invite('sara', 'ali', 'invite')->assertOk();
        $this->invite('sara', 'omar', 'invite')->assertStatus(422);
        $this->invite('sara', 'omar')->assertStatus(409);
        $this->assertBalances(1000, 100, 1);
    }

    public function test_reset_forgets_referrals(): void
    {
        $this->invite('sara', 'ali')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();

        $this->send('/deposit', ['account' => 'sara', 'cents' => 5])->assertOk();
        $this->assertBalances(0, 5, 0);

        $this->postJson('/reset', ['accounts' => ['ali' => 0, 'sara' => 0, 'omar' => 0]])->assertOk();
        $this->invite('sara', 'omar')->assertOk();
    }
}
