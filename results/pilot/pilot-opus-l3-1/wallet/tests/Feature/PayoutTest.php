<?php

namespace Tests\Feature;

use App\Models\PayoutLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertStatus(200);
    }

    private function ask(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    /** Each line is [to, cents]. */
    private function pay(string $payout, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->ask('/payouts', ['payout' => $payout, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omid' => $omid, 'sara' => $sara]]);
    }

    public function test_everybody_gets_the_money(): void
    {
        $this->pay('P-77', [['sara', 300], ['omid', 500], ['sara', 200]])->assertStatus(200);
        $this->assertBalances(0, 500, 500);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 200)
            ->assertJsonPath('entries.1.cents', 300)
            ->assertJsonPath('entries.1.reason', 'payout P-77 from ali');
    }

    public function test_nobody_gets_anything_when_the_money_is_not_enough_for_all(): void
    {
        $this->pay('P-77', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->pay('P-77', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/sara')->assertJsonCount(1, 'entries');
        $this->pay('P-77', [['sara', 500], ['omid', 500]])->assertStatus(200);
        $this->assertBalances(0, 500, 500);
    }

    public function test_the_payer_needs_the_whole_sum_even_when_in_the_list(): void
    {
        $this->pay('P-1', [['ali', 600], ['sara', 600]])->assertStatus(409);
        $this->pay('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->assertBalances(600, 400, 0);
    }

    public function test_a_name_is_used_once(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertStatus(200);
        $this->pay('P-77', [['sara', 100]])->assertStatus(409);
        $this->pay('P-77', [['ali', 50]], null, 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->pay('P-77', [['sara', 100]], 'again')->assertStatus(200);
        $this->pay('P-77', [['sara', 100]], 'again')->assertStatus(200);
        $this->pay('P-77', [['sara', 200]], 'again')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_unknown_and_wrong_requests(): void
    {
        $this->pay('P-77', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->pay('P-77', [['sara', 100]], null, 'nobody')->assertStatus(404);
        $this->pay('P-77', [])->assertStatus(400);
        foreach ([0, -1, 1.5, '5', null] as $wrong) {
            $this->pay('P-77', [['sara', 100], ['omid', $wrong]])->assertStatus(400);
        }
        $line = ['to' => 'sara', 'cents' => 100];
        foreach ([null, 'sara', $line, ['sara'], [['cents' => 100]], [['to' => 'sara']]] as $wrong) {
            $this->ask('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $wrong])->assertStatus(400);
        }
        $this->ask('/payouts', ['from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->ask('/payouts', ['payout' => 'P-77', 'lines' => [$line]])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_does_not_count_as_putting_money_in(): void
    {
        $this->ask('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertStatus(200);
        $this->pay('P-77', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(900, 100, 0);
        $this->ask('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->assertBalances(900, 601, 500);
    }

    private function cancel(string $payout, ?string $key = null): TestResponse
    {
        return $this->ask('/payouts/cancel', ['payout' => $payout], $key);
    }

    public function test_cancelling_brings_all_the_money_back_once(): void
    {
        $this->pay('P-77', [['sara', 300], ['omid', 500], ['sara', 200]])->assertStatus(200);
        $this->cancel('P-77', 'again')->assertStatus(200);
        $this->cancel('P-77', 'again')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'cancelled payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -200)
            ->assertJsonPath('entries.1.cents', -300)
            ->assertJsonPath('entries.1.reason', 'cancelled payout P-77 from ali');

        $this->cancel('P-77')->assertStatus(409);
        $this->pay('P-77', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_nothing_comes_back_when_somebody_has_spent_the_money(): void
    {
        $this->pay('P-77', [['sara', 300], ['omid', 500]])->assertStatus(200);
        $this->ask('/withdraw', ['account' => 'omid', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(200, 300, 499);
        $this->getJson('/accounts/sara')->assertJsonCount(2, 'entries');

        $this->ask('/deposit', ['account' => 'omid', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_with_the_payer_in_the_list(): void
    {
        $this->pay('P-77', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->cancel('P-77')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_payouts_from_before_cancelling_existed_can_be_cancelled(): void
    {
        $this->pay('P-77', [['sara', 300], ['omid', 500], ['sara', 200]])->assertStatus(200);
        $this->pay('P-78', [['ali', 100]], null, 'sara')->assertStatus(200);
        PayoutLine::query()->delete();
        $this->cancel('P-78')->assertStatus(200);
        $this->cancel('P-77')->assertStatus(200);
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_an_old_payout_with_an_unclear_list_is_not_cancelled(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'x from ali' => 1000, 'sara' => 0]])->assertStatus(200);
        $this->pay('P from x', [['sara', 100]])->assertStatus(200);
        $this->pay('P', [['sara', 200]], null, 'x from ali')->assertStatus(200);
        PayoutLine::query()->delete();
        $this->cancel('P')->assertStatus(409);
        $this->getJson('/accounts/sara')->assertJsonPath('cents', 300);
    }

    public function test_unknown_and_wrong_cancellations(): void
    {
        $this->cancel('P-77')->assertStatus(404);
        $this->ask('/payouts/cancel', [])->assertStatus(400);
        $this->ask('/payouts/cancel', ['payout' => 77])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
        $this->pay('P-77', [['sara', 100]], 'one')->assertStatus(200);
        $this->cancel('P-77', 'one')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_reset_forgets_the_lines_of_payouts(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertStatus(200);
        $this->assertSame(0, PayoutLine::count());
        $this->cancel('P-77')->assertStatus(404);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertStatus(200);
        $this->pay('P-77', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(900, 100, 0);
    }
}
