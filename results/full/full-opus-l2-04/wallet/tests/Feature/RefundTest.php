<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500])->assertStatus(200);
    }

    public function test_an_order_is_paid_back_in_parts_and_never_more(): void
    {
        $this->refund(500)->assertStatus(200)->assertExactJson(['ok' => true]);
        $this->assertBalance(9000);
        $this->refund(1001)->assertStatus(409);
        $this->refund(PHP_INT_MAX)->assertStatus(409);
        $this->assertBalance(9000);
        $this->refund(1000)->assertStatus(200);
        $this->refund(1)->assertStatus(409);
        $this->assertBalance(10000);

        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 1000)
            ->assertJsonPath('entries.0.reason', 'refund of order A-1001');
    }

    public function test_the_same_key_refunds_once(): void
    {
        $this->refund(500, 'same')->assertStatus(200);
        $this->refund(500, 'same')->assertStatus(200);
        $this->assertBalance(9000);
        $this->refund(400, 'same')->assertStatus(422);
        $this->assertBalance(9000);
    }

    public function test_wrong_requests_move_nothing(): void
    {
        $this->send('/refund', ['order' => 'unknown', 'cents' => 500])->assertStatus(404);
        $this->send('/refund', ['cents' => 500])->assertStatus(400);
        foreach ([0, -5, 1.5, '500', null] as $cents) {
            $this->refund($cents)->assertStatus(400);
        }
        $this->postJson('/refund', ['order' => 'A-1001', 'cents' => 500], ['Idempotency-Key' => ''])->assertStatus(400);
        $this->assertBalance(8500);
    }

    public function test_a_refunded_order_cannot_be_paid_again(): void
    {
        $this->refund(1500)->assertStatus(200);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500])->assertStatus(409);
        $this->assertBalance(10000);
    }

    public function test_reset_forgets_refunds(): void
    {
        $this->refund(1500)->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
        $this->refund(500)->assertStatus(404);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500])->assertStatus(200);
        $this->refund(1500)->assertStatus(200);
        $this->assertBalance(10000);
    }

    private function refund(mixed $cents, ?string $key = null): TestResponse
    {
        return $this->send('/refund', ['order' => 'A-1001', 'cents' => $cents], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertBalance(int $cents): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $cents, 'sara' => 0]]);
    }
}
