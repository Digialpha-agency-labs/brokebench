<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 200);
    }

    private function send(string $path, array $body, int $status, ?string $key = null): void
    {
        $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys])->assertStatus($status);
    }

    private function assertAli(int $cents): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $cents, 'sara' => 0]]);
    }

    public function test_an_order_is_paid_back_in_parts_and_never_more(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 200);
        $this->assertAli(9000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1001], 409);
        $this->assertAli(9000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1000], 200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1], 409);
        $this->assertAli(10000);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'refund A-1001');
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 409);
    }

    public function test_the_same_key_refunds_once(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 200, 'same');
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 200, 'same');
        $this->assertAli(9000);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 400], 422, 'same');
        $this->assertAli(9000);
    }

    public function test_bad_requests_move_nothing(): void
    {
        $this->send('/refund', ['order' => 'B-1', 'cents' => 500], 404);
        $this->send('/refund', ['cents' => 500], 400);
        foreach ([0, -5, 1.5, '500', null] as $cents) {
            $this->send('/refund', ['order' => 'A-1001', 'cents' => $cents], 400);
        }
        $this->postJson('/refund', ['order' => 'A-1001', 'cents' => 500])->assertStatus(400);
        $this->assertAli(8500);
    }

    public function test_reset_forgets_refunds(): void
    {
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1500], 200);
        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 500], 404);
        $this->send('/purchase', ['account' => 'ali', 'order' => 'A-1001', 'cents' => 1500], 200);
        $this->send('/refund', ['order' => 'A-1001', 'cents' => 1500], 200);
        $this->assertAli(10000);
    }
}
