<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CouponTest extends TestCase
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
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omar' => $omar]]);
    }

    public function test_each_customer_gets_the_money_once_until_the_coupon_is_used_up(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 2])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(409);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'omar'])->assertStatus(409);

        $this->assertBalances(1500, 500, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'coupon SPRING');
    }

    public function test_the_same_key_gets_the_same_answer_and_pays_once(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 5];
        $this->send('/coupons', $coupon, 'make')->assertOk();
        $this->send('/coupons', $coupon, 'make')->assertOk();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'], 'redeem')->assertStatus(422);

        $this->assertBalances(1500, 0, 0);
    }

    public function test_an_existing_code_is_refused(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 5])->assertOk();
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 900, 'uses' => 5])->assertStatus(409);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();

        $this->assertBalances(1500, 0, 0);
    }

    public function test_unknown_coupon_or_customer(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'WINTER', 'account' => 'ali'])->assertNotFound();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'nobody'])->assertNotFound();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
    }

    public function test_bad_requests(): void
    {
        $good = ['code' => 'SPRING', 'cents' => 500, 'uses' => 5];
        foreach ([['code' => ''], ['cents' => 0], ['cents' => '500'], ['uses' => 0], ['uses' => 1.5], ['uses' => null]] as $bad) {
            $this->send('/coupons', [...$good, ...$bad])->assertStatus(400);
        }
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons/redeem', ['account' => 'ali'])->assertStatus(400);
        $this->postJson('/coupons', $good)->assertStatus(400);
    }

    public function test_reset_forgets_coupons(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 1];
        $this->send('/coupons', $coupon)->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 0]])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertNotFound();
        $this->send('/coupons', $coupon)->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
    }
}
