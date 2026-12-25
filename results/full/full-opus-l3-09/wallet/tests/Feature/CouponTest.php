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

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function coupon(int $uses = 100): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => $uses])->assertOk();
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_money_arrives_and_is_written_in_the_book(): void
    {
        $this->coupon();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();

        $this->assertBalances(1500, 0, 0);
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 500)
            ->assertJsonPath('entries.0.reason', 'coupon SPRING');
    }

    public function test_a_code_is_made_once(): void
    {
        $this->coupon();
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 900, 'uses' => 1])->assertStatus(409);
    }

    public function test_a_second_try_is_refused_and_does_not_cost_a_use(): void
    {
        $this->coupon(2);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(409);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'omar'])->assertStatus(409);

        $this->assertBalances(1500, 500, 0);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->coupon();
        $body = ['code' => 'SPRING', 'account' => 'ali'];
        $this->send('/coupons/redeem', $body, 'again')->assertOk();
        $this->send('/coupons/redeem', $body, 'again')->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'], 'again')->assertStatus(422);

        $this->assertBalances(1500, 0, 0);
    }

    public function test_unknown_coupon_or_customer(): void
    {
        $this->coupon();
        $this->send('/coupons/redeem', ['code' => 'WINTER', 'account' => 'ali'])->assertStatus(404);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'nobody'])->assertStatus(404);
    }

    public function test_bad_requests(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->send('/coupons', ['code' => 'BAD', 'cents' => 500, 'uses' => $bad])->assertStatus(400);
            $this->send('/coupons', ['code' => 'BAD', 'cents' => $bad, 'uses' => 5])->assertStatus(400);
        }
        $this->send('/coupons', ['cents' => 500, 'uses' => 5])->assertStatus(400);
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons/redeem', ['account' => 'ali'])->assertStatus(400);
        $this->postJson('/coupons', ['code' => 'BAD', 'cents' => 500, 'uses' => 5])->assertStatus(400);
    }

    public function test_reset_forgets_coupons(): void
    {
        $this->coupon();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
        $this->reset();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(404);
        $this->coupon();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
        $this->assertBalances(1500, 0, 0);
    }
}
