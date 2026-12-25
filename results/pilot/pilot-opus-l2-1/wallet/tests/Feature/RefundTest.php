<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'pay')->assertOk();
    }

    public function test_an_order_is_paid_back_in_parts_and_never_more_than_was_paid(): void
    {
        $this->refund(500, 'r1')->assertOk();
        $this->assertBalance(9000);
        $this->refund(1001, 'r2')->assertStatus(409);
        $this->refund(PHP_INT_MAX, 'r3')->assertStatus(409);
        $this->assertBalance(9000);
        $this->refund(1000, 'r4')->assertOk();
        $this->refund(1, 'r5')->assertStatus(409);
        $this->assertBalance(10000);

        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'refund A-1001');
    }

    public function test_the_same_key_refunds_once(): void
    {
        $this->refund(500, 'r1')->assertOk();
        $this->refund(500, 'r1')->assertOk();
        $this->assertBalance(9000);
        $this->refund(600, 'r1')->assertStatus(422);

        // A refused refund stays refused under its key.
        $this->refund(1200, 'r2')->assertStatus(409);
        $this->refund(1200, 'r2')->assertStatus(409);
        $this->assertBalance(9000);
    }

    public function test_bad_requests_and_unknown_orders(): void
    {
        $this->send('/refund', ['order' => 'B-1', 'cents' => 500], 'r1')->assertNotFound();
        $this->send('/refund', ['cents' => 500], 'r2')->assertStatus(400);
        $this->refund(0, 'r3')->assertStatus(400);
        $this->refund(-5, 'r4')->assertStatus(400);
        $this->refund('500', 'r5')->assertStatus(400);
        $this->postJson('/refund', ['order' => 'A-1001', 'cents' => 500])->assertStatus(400);
        $this->assertBalance(8500);
    }

    public function test_a_refunded_order_cannot_be_paid_again(): void
    {
        $this->refund(1500, 'r1')->assertOk();
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'again')->assertStatus(409);
        $this->assertBalance(10000);
    }

    public function test_reset_forgets_refunds(): void
    {
        $this->refund(1500, 'r1')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
        $this->refund(1500, 'r1')->assertNotFound();
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'pay')->assertOk();
        $this->refund(1500, 'r2')->assertOk();
        $this->assertBalance(10000);
    }

    private function refund(mixed $cents, string $key): TestResponse
    {
        return $this->send('/refund', ['order' => 'A-1001', 'cents' => $cents], $key);
    }

    private function send(string $path, array $body, string $key): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalance(int $cents): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $cents, 'sara' => 0]]);
    }
}
