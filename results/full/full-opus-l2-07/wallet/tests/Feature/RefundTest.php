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
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'buy')->assertStatus(200);
    }

    public function test_an_order_is_paid_back_in_parts_and_never_more(): void
    {
        $this->refund(500, 'r1')->assertStatus(200);
        $this->assertBalance(9000);
        $this->refund(1001, 'r2')->assertStatus(409);
        $this->assertBalance(9000);
        $this->refund(1000, 'r3')->assertStatus(200);
        $this->assertBalance(10000);
        $this->refund(1, 'r4')->assertStatus(409);
        $this->assertBalance(10000);
    }

    public function test_the_same_key_pays_back_once(): void
    {
        $this->refund(500, 'r1')->assertStatus(200);
        $this->refund(500, 'r1')->assertStatus(200);
        $this->refund(400, 'r1')->assertStatus(422);
        $this->assertBalance(9000);
    }

    public function test_bad_requests_move_nothing(): void
    {
        $this->send('/refund', ['order' => 'nope', 'cents' => 500], 'r1')->assertStatus(404);
        $this->send('/refund', ['cents' => 500], 'r2')->assertStatus(400);
        foreach ([0, -5, 1.5, '500', null] as $i => $cents) {
            $this->refund($cents, "bad$i")->assertStatus(400);
        }
        $this->postJson('/refund', ['order' => 'A-1001', 'cents' => 500])->assertStatus(400);
        $this->assertBalance(8500);
    }

    public function test_a_refunded_order_cannot_be_paid_again(): void
    {
        $this->refund(1500, 'r1')->assertStatus(200);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'buy2')->assertStatus(409);
        $this->assertBalance(10000);
    }

    public function test_reset_forgets_refunds(): void
    {
        $this->refund(1500, 'r1')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
        $this->refund(1500, 'r1')->assertStatus(404);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'buy')->assertStatus(200);
        $this->refund(1500, 'r2')->assertStatus(200);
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

    private function assertBalance(int $ali): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => 0]]);
    }
}
