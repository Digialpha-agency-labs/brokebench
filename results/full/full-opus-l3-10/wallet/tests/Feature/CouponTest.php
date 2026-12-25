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

    public function test_each_customer_gets_the_money_once_until_the_coupon_is_used_up(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 2])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(409);
        // The refused request did not cost a use.
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'omar'])->assertStatus(409);

        $this->assertBalances(1500, 500, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 500)->assertJsonPath('entries.0.reason', 'coupon SPRING');
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $coupon = ['code' => 'SPRING', 'cents' => 500, 'uses' => 5];
        $this->send('/coupons', $coupon, 'make')->assertOk();
        $this->send('/coupons', $coupon, 'make')->assertOk();
        $this->send('/coupons', $coupon)->assertStatus(409);

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'], 'redeem')->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'sara'], 'redeem')->assertStatus(422);

        $this->assertBalances(1500, 0, 0);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 5])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'WINTER', 'account' => 'ali'])->assertStatus(404);
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'nobody'])->assertStatus(404);
        $this->send('/coupons/redeem', ['code' => 'SPRING'])->assertStatus(400);
        $this->send('/coupons/redeem', ['account' => 'ali'])->assertStatus(400);
        $this->send('/coupons', ['cents' => 500, 'uses' => 5])->assertStatus(400);
        $this->send('/coupons', ['code' => 'NEW', 'cents' => 0, 'uses' => 5])->assertStatus(400);
        foreach ([null, 0, -1, 1.5, '5'] as $uses) {
            $this->send('/coupons', ['code' => 'NEW', 'cents' => 500, 'uses' => $uses])->assertStatus(400);
        }
        $this->postJson('/coupons', ['code' => 'NEW', 'cents' => 500, 'uses' => 5])->assertStatus(400);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_coupons(): void
    {
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 0]])->assertOk();

        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertStatus(404);
        $this->send('/coupons', ['code' => 'SPRING', 'cents' => 500, 'uses' => 1])->assertOk();
        $this->send('/coupons/redeem', ['code' => 'SPRING', 'account' => 'ali'])->assertOk();
    }
}
