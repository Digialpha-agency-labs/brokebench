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
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'pay')->assertStatus(200);
    }

    private function send(string $path, array $body, string $key): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalance(int $cents): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $cents, 'sara' => 0]]);
    }

    public function test_an_order_is_refunded_in_parts_until_nothing_is_left(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 'r1')->assertStatus(200);
        $this->assertBalance(9000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1001], 'r2')->assertStatus(409);
        $this->assertBalance(9000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1000], 'r3')->assertStatus(200);
        $this->assertBalance(10000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1], 'r4')->assertStatus(409);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'refund A-1001');
    }

    public function test_the_same_key_refunds_once(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 'r1')->assertStatus(200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 'r1')->assertStatus(200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 600], 'r1')->assertStatus(422);
        $this->assertBalance(9000);
    }

    public function test_bad_requests_move_nothing(): void
    {
        $this->send('/refund', ['order' => 'B-1', 'cents' => 500], 'r1')->assertStatus(404);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 0], 'r2')->assertStatus(400);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => '500'], 'r3')->assertStatus(400);
        $this->send('/refund', ['cents' => 500], 'r4')->assertStatus(400);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => PHP_INT_MAX], 'r5')->assertStatus(409);
        $this->postJson('/refund', ['order' => 'A-1001', 'cents' => 500])->assertStatus(400);
        $this->assertBalance(8500);
    }

    public function test_reset_forgets_refunds(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1500], 'r1')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 'r1')->assertStatus(404);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 'pay')->assertStatus(200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1500], 'r2')->assertStatus(200);
        $this->assertBalance(10000);
    }
}
