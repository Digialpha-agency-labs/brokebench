<?php

namespace Tests\Feature;

use App\Models\PayoutLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayoutCancelTest extends TestCase
{
    use RefreshDatabase;

    private const LINES = [['to' => 'sara', 'cents' => 300], ['to' => 'omid', 'cents' => 500], ['to' => 'sara', 'cents' => 200]];

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reset();
    }

    public function test_everybody_gives_the_money_back(): void
    {
        $this->pay('P-77', self::LINES);
        $this->cancel('P-77')->assertStatus(200)->assertExactJson(['ok' => true]);
        $this->assertBalances(1000, 0, 0);

        $this->getJson('/accounts/ali')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'cancelled payout P-77');
        $this->getJson('/accounts/sara')->assertJsonCount(5, 'entries')
            ->assertJsonPath('entries.0.cents', -200)->assertJsonPath('entries.0.reason', 'cancelled payout P-77 from ali')
            ->assertJsonPath('entries.1.cents', -300);
    }

    public function test_one_time_only_and_the_name_stays_used(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]]);
        $this->post_('/deposit', ['account' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->cancel('P-77', 'key')->assertStatus(200);
        $this->cancel('P-77', 'key')->assertStatus(200);
        $this->cancel('P-77')->assertStatus(409);
        $this->cancel('P-78', 'key')->assertStatus(422);
        $this->assertBalances(1000, 0, 100);
        $this->post_('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => self::LINES])->assertStatus(409);
    }

    public function test_nothing_moves_when_somebody_has_spent_it_and_it_can_be_tried_again(): void
    {
        $this->pay('P-77', self::LINES);
        // Enough for each line of sara, but not for both.
        $this->post_('/withdraw', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(0, 500, 499);

        $this->post_('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->pay('P-77', [['to' => 'ali', 'cents' => 600], ['to' => 'omid', 'cents' => 400]]);
        $this->post_('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(409);
        $this->post_('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_payouts_from_before_we_kept_the_lines(): void
    {
        $this->pay('p-77', [['to' => 'omid', 'cents' => 100]]);
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100], ['to' => 'omid', 'cents' => 50], ['to' => 'sara', 'cents' => 100]]);
        $this->pay('P-78', [['to' => 'sara', 'cents' => 10]]);
        PayoutLine::query()->delete();

        $this->cancel('P-77')->assertStatus(200);
        $this->assertBalances(890, 100, 10);
        $this->cancel('P-77')->assertStatus(409);
        $this->cancel('p-77')->assertStatus(200);
        $this->assertBalances(990, 0, 10);
    }

    public function test_unknown_payout_and_wrong_input(): void
    {
        $this->pay('P-77', [['to' => 'sara', 'cents' => 100]]);
        $this->cancel('P-78')->assertStatus(404);
        $this->cancel('p-77')->assertStatus(404);
        $this->cancel(null)->assertStatus(400);
        $this->cancel(77)->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
        $this->assertBalances(900, 0, 100);
    }

    public function test_reset_forgets_cancelled_payouts(): void
    {
        $this->pay('P-77', self::LINES);
        $this->cancel('P-77')->assertStatus(200);
        $this->reset();
        $this->assertDatabaseCount('payout_lines', 0);
        $this->cancel('P-77')->assertStatus(404);
        $this->pay('P-77', self::LINES);
        $this->cancel('P-77')->assertStatus(200);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omid' => 0, 'sara' => 0]])->assertStatus(200);
    }

    private function pay(string $payout, array $lines): void
    {
        $this->post_('/payouts', ['payout' => $payout, 'from' => 'ali', 'lines' => $lines])->assertStatus(200);
    }

    private function cancel(mixed $payout, ?string $key = null): TestResponse
    {
        return $this->post_('/payouts/cancel', ['payout' => $payout], $key);
    }

    private function post_(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'auto-'.++$this->keys]);
    }

    private function assertBalances(int $ali, int $omid, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omid' => $omid, 'sara' => $sara]]);
    }
}
