<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CouponTest extends TestCase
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

    public function test_a_coupon_is_limited_per_customer_and_in_total(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 2])->assertStatus(200);

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(409);
        // The refused attempt has not eaten the second use.
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'omar'])->assertStatus(409);

        $this->assertBalances(1500, 500, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'coupon SPRING');
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 2];
        $this->send('/coupons', $coupon, 'make')->assertStatus(200);
        $this->send('/coupons', $coupon, 'make')->assertStatus(200);
        $this->send('/coupons', $coupon)->assertStatus(409);

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'], 'redeem')->assertStatus(422);

        $this->assertBalances(1500, 0, 0);
    }

    public function test_bad_and_unknown_requests(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->send('/coupons', ['code' => 'SPRING', 'cents' => $bad, 'uses' => 1])->assertStatus(400);
            $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => $bad])->assertStatus(400);
        }
        $this->send('/coupons', ['cents' => 500, 'uses' => 1])->assertStatus(400);
        $this->postJson('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertStatus(400);

        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'nobody'])->assertStatus(404);
        $this->send('/coupons/redeem', ['code' => 'WINTER', 'account' => 'ali'])->assertStatus(404);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_coupons(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(200);

        $this->postJson('/reset', ['accounts' => ['ali' => 0]])->assertStatus(200);

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(404);
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertStatus(200);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(200);
    }
}
