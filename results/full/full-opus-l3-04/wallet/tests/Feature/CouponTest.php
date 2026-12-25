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
        $this->reset();
    }

    public function test_a_customer_gets_the_money_one_time(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 2])->assertStatus(200);
        $this->redeem('SPRING', 'ali')->assertStatus(200);
        $this->redeem('SPRING', 'ali')->assertStatus(409);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 0]);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'coupon SPRING');

        // The refused second try did not use up the coupon.
        $this->redeem('SPRING', 'sara')->assertStatus(200);
        $this->redeem('SPRING', 'omar')->assertStatus(409);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 500]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 5];
        $this->send('/coupons', $coupon, 'make')->assertStatus(200);
        $this->send('/coupons', $coupon, 'make')->assertStatus(200);
        $this->send('/coupons', $coupon)->assertStatus(409);

        $this->redeem('SPRING', 'ali', 'get')->assertStatus(200);
        $this->redeem('SPRING', 'ali', 'get')->assertStatus(200);
        $this->redeem('SPRING', 'sara', 'get')->assertStatus(422);
        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 0]);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 5])->assertStatus(200);
        $this->redeem('WINTER', 'ali')->assertStatus(404);
        $this->redeem('SPRING', 'nobody')->assertStatus(404);
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons', ['cents' => 500, 'uses' => 5])->assertStatus(400);
        $this->send('/coupons', ['code' => 'A', 'cents' => 0, 'uses' => 5])->assertStatus(400);
        $this->send('/coupons', ['code' => 'A', 'cents' => 500, 'uses' => 0])->assertStatus(400);
        $this->send('/coupons', ['code' => 'A', 'cents' => 500, 'uses' => '5'])->assertStatus(400);
        $this->send('/coupons', ['code' => 'A', 'cents' => 500])->assertStatus(400);
        $this->postJson('/coupons', ['code' => 'A', 'cents' => 500, 'uses' => 5])->assertStatus(400);
    }

    public function test_reset_forgets_coupons(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 1];
        $this->send('/coupons', $coupon)->assertStatus(200);
        $this->redeem('SPRING', 'ali')->assertStatus(200);
        $this->reset();
        $this->redeem('SPRING', 'ali')->assertStatus(404);
        $this->send('/coupons', $coupon)->assertStatus(200);
        $this->redeem('SPRING', 'ali')->assertStatus(200);
        $this->assertDatabaseCount('coupon_redemptions', 1);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function redeem(string $code, string $account, ?string $key = null): TestResponse
    {
        return $this->send('/coupons/redeem', ['code' => $code, 'account' => $account], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'auto-'.++$this->keys]);
    }

    private function assertBalances(array $accounts): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $accounts]);
    }
}
