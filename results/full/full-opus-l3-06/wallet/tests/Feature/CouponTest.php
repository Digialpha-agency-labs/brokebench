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

    public function test_a_customer_gets_the_money_once(): void
    {
        $this->coupon()->assertStatus(200);
        $this->redeem('ali')->assertStatus(200);
        $this->redeem('ali')->assertStatus(409);

        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 0]);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'coupon SPRING');
    }

    public function test_a_refused_second_try_does_not_use_up_the_coupon(): void
    {
        $this->coupon(uses: 2);
        $this->redeem('ali')->assertStatus(200);
        $this->redeem('ali')->assertStatus(409);
        $this->redeem('sara')->assertStatus(200);
        $this->redeem('omar')->assertStatus(409);

        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 500]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->coupon(key: 'make')->assertStatus(200);
        $this->coupon(key: 'make')->assertStatus(200);
        $this->coupon(uses: 5, key: 'make')->assertStatus(422);
        $this->redeem('ali', key: 'redeem')->assertStatus(200);
        $this->redeem('ali', key: 'redeem')->assertStatus(200);
        $this->redeem('sara', key: 'redeem')->assertStatus(422);

        $this->assertBalances(['ali' => 1500, 'omar' => 0, 'sara' => 0]);
    }

    public function test_an_existing_code_is_refused(): void
    {
        $this->coupon()->assertStatus(200);
        $this->coupon()->assertStatus(409);
    }

    public function test_unknown_coupon_or_customer(): void
    {
        $this->redeem('ali')->assertStatus(404);
        $this->coupon();
        $this->redeem('nobody')->assertStatus(404);
    }

    public function test_bad_requests(): void
    {
        $good = ['code' => 'SPRING', 'cents' => 500, 'uses' => 100];
        foreach ([['code' => ''], ['cents' => 0], ['cents' => 1.5], ['uses' => 0], ['uses' => '3'], ['uses' => null]] as $bad) {
            $this->send('/coupons', [...$good, ...$bad])->assertStatus(400);
        }
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons/redeem', ['account' => 'ali'])->assertStatus(400);
        $this->postJson('/coupons', $good)->assertStatus(400);
    }

    public function test_reset_forgets_coupons(): void
    {
        $this->coupon();
        $this->redeem('ali');
        $this->reset();

        $this->redeem('ali')->assertStatus(404);
        $this->coupon()->assertStatus(200);
        $this->redeem('ali')->assertStatus(200);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function coupon(int $uses = 100, ?string $key = null): TestResponse
    {
        return $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => $uses], $key);
    }

    private function redeem(string $account, ?string $key = null): TestResponse
    {
        return $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => $account], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertBalances(array $balances): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $balances]);
    }
}
