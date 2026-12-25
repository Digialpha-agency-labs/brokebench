<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reset();
    }

    public function test_everybody_gets_the_money(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 300], ['to' => 'omid', 'cents' => 500], ['to' => 'sara', 'cents' => 200]])
            ->assertStatus(200)->assertExactJson(['ok' => true]);
        $this->assertBalances(['ali' => 0, 'omid' => 500, 'sara' => 500]);

        $this->getJson('/accounts/ali')->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 200)->assertJsonPath('entries.0.reason', 'payout P-77 from ali')
            ->assertJsonPath('entries.1.cents', 300);
    }

    public function test_not_enough_for_the_whole_list_moves_nothing_and_keeps_the_name_free(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 600], ['to' => 'omid', 'cents' => 401]])->assertStatus(409);
        $this->pay('P-77', [['to' => 'ali', 'cents' => 600], ['to' => 'omid', 'cents' => 401]])->assertStatus(409);
        $this->pay('P-77', [['to' => 'sara', 'cents' => PHP_INT_MAX], ['to' => 'omid', 'cents' => 1]])->assertStatus(409);
        $this->assertNothingMoved();

        $this->pay('P-77', [['to' => 'sara', 'cents' => 600], ['to' => 'omid', 'cents' => 400]])->assertStatus(200);
        $this->assertBalances(['ali' => 0, 'omid' => 400, 'sara' => 600]);
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->pay('P-77', [['to' => 'ali', 'cents' => 600], ['to' => 'omid', 'cents' => 400]])->assertStatus(200);
        $this->assertBalances(['ali' => 600, 'omid' => 400, 'sara' => 0]);
    }

    public function test_a_name_is_used_one_time(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(200);
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(409);
        $this->pay('P-77', [['to' => 'omid', 'cents' => 50]], from: 'sara')->assertStatus(409);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);

        $this->pay('p-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(200);
        $this->assertBalances(['ali' => 800, 'omid' => 0, 'sara' => 200]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $lines = [['to' => 'sara', 'cents' => 100]];
        $this->pay('P-77', $lines, 'key')->assertStatus(200);
        $this->pay('P-77', $lines, 'key')->assertStatus(200);
        $this->pay('P-78', $lines, 'key')->assertStatus(422);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);
    }

    public function test_unknown_accounts(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100], ['to' => 'nobody', 'cents' => 100]])->assertStatus(404);
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]], from: 'nobody')->assertStatus(404);
        $this->assertNothingMoved();
    }

    #[DataProvider('wrongBodies')]
    public function test_wrong_input(array $change): void
    {
        $body = ['payout' => 'P-77', 'from' => 'ali', 'lines' => [['to' => 'sara', 'cents' => 100]]];
        $this->send(array_merge($body, $change))->assertStatus(400);
        $this->assertNothingMoved();
    }

    public static function wrongBodies(): array
    {
        $good = ['to' => 'sara', 'cents' => 100];

        return [
            'no name' => [['payout' => null]],
            'name is a number' => [['payout' => 77]],
            'no payer' => [['from' => null]],
            'no list' => [['lines' => null]],
            'empty list' => [['lines' => []]],
            'list is a text' => [['lines' => 'sara']],
            'one line without a list' => [['lines' => $good]],
            'line is a text' => [['lines' => [$good, 'sara']]],
            'line without a person' => [['lines' => [$good, ['cents' => 100]]]],
            'line without an amount' => [['lines' => [$good, ['to' => 'omid']]]],
            'zero' => [['lines' => [$good, ['to' => 'omid', 'cents' => 0]]]],
            'negative' => [['lines' => [$good, ['to' => 'omid', 'cents' => -50]]]],
            'fraction' => [['lines' => [$good, ['to' => 'omid', 'cents' => 1.5]]]],
            'amount is a text' => [['lines' => [$good, ['to' => 'omid', 'cents' => '100']]]],
        ];
    }

    public function test_the_key_is_required(): void
    {
        $this->postJson('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => [['to' => 'sara', 'cents' => 100]]])->assertStatus(400);
        $this->assertNothingMoved();
    }

    public function test_a_payout_is_not_a_deposit(): void
    {
        $this->postJson('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'], ['Idempotency-Key' => 'invite'])->assertStatus(200);
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(200);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(200);
        $this->reset();
        $this->assertNothingMoved();
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]])->assertStatus(200);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omid' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function pay(string $payout, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        return $this->send(['payout' => $payout, 'from' => $from, 'lines' => $lines], $key);
    }

    private function send(array $body, ?string $key = null): TestResponse
    {
        return $this->postJson('/payouts', $body, ['Idempotency-Key' => $key ?? 'auto-'.++$this->keys]);
    }

    private function assertNothingMoved(): void
    {
        $this->assertBalances(['ali' => 1000, 'omid' => 0, 'sara' => 0]);
        $this->assertDatabaseCount('payouts', 0);
        $this->assertDatabaseCount('entries', 3);
    }

    private function assertBalances(array $accounts): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $accounts]);
    }
}
