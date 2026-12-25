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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'test-'.++$this->keys]);
    }

    /** @param  list<array{string, mixed}>  $lines */
    private function payout(string $name, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $name, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omid' => $omid]]);
    }

    public function test_everybody_in_the_list_gets_the_money(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 200], ['sara', 300]])->assertOk();

        $this->assertBalances(0, 800, 200);
        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 300)
            ->assertJsonPath('entries.1.cents', 500)
            ->assertJsonPath('entries.1.reason', 'payout P-1 from ali');
    }

    public function test_nobody_gets_anything_when_there_is_not_enough_for_all(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->payout('P-1', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        // The payer being in the list does not help.
        $this->payout('P-1', [['ali', 600], ['sara', 600]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // A refused payout does not use up the name.
        $this->payout('P-1', [['sara', 500], ['omid', 500]])->assertOk();
        $this->assertBalances(0, 500, 500);
    }

    public function test_a_name_is_used_once_and_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-1', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-1', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-1', [['sara', 200]], 'friday')->assertStatus(422);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->payout('P-1', [['ali', 10]], null, 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);

        $this->payout('P-2', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 200, 0);
    }

    public function test_bad_and_unknown_things_are_refused(): void
    {
        $this->payout('P-1', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-1', [['sara', 100]], null, 'nobody')->assertStatus(404);

        $this->payout('P-1', [])->assertStatus(400);
        foreach ([null, 0, -1, 1.5, '1'] as $cents) {
            $this->payout('P-1', [['sara', 100], ['omid', $cents]])->assertStatus(400);
        }
        foreach ([null, 'sara', ['sara'], [['to' => 'sara']], [['cents' => 5]], ['to' => 'sara', 'cents' => 5]] as $lines) {
            $this->send('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);
        }
        $lines = [['to' => 'sara', 'cents' => 5]];
        $this->send('/payouts', ['from' => 'ali', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-1', 'lines' => $lines])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_not_putting_money_in(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertOk();
        $this->payout('P-2', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 200, 0);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();

        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);

        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->assertDatabaseEmpty('payout_lines');
        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(404);
    }

    public function test_a_payout_is_cancelled_once(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 200], ['sara', 300]])->assertOk();

        $this->send('/payouts/cancel', ['payout' => 'P-1'], 'back')->assertOk();
        $this->send('/payouts/cancel', ['payout' => 'P-1'], 'back')->assertOk();
        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 1000)
            ->assertJsonPath('entries.0.reason', 'cancelled payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -300)
            ->assertJsonPath('entries.1.cents', -500)
            ->assertJsonPath('entries.1.reason', 'cancelled payout P-1 from ali');

        // Enough money for a second time, but it is refused. The name stays used.
        $this->send('/deposit', ['account' => 'sara', 'cents' => 5000])->assertOk();
        $this->send('/deposit', ['account' => 'omid', 'cents' => 5000])->assertOk();
        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(409);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(1000, 5000, 5000);
    }

    public function test_nothing_comes_back_when_somebody_has_not_enough(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 200], ['omid', 300]])->assertOk();
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1])->assertOk();

        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(409);
        $this->assertBalances(0, 500, 499);

        // A refused cancellation can be tried again.
        $this->send('/deposit', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payer_in_the_list_needs_the_money_of_their_own_line(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 600])->assertOk();
        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(409);
        $this->assertBalances(0, 400, 0);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 600])->assertOk();
        $this->send('/payouts/cancel', ['payout' => 'P-1'])->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_bad_and_unknown_payouts_is_refused(): void
    {
        $this->send('/payouts/cancel', ['payout' => 'P-9'])->assertStatus(404);
        foreach ([[], ['payout' => null], ['payout' => ''], ['payout' => 5]] as $body) {
            $this->send('/payouts/cancel', $body)->assertStatus(400);
        }
        $this->postJson('/payouts/cancel', ['payout' => 'P-9'])->assertStatus(400);
    }

    public function test_payouts_from_before_the_lines_were_kept_can_be_cancelled(): void
    {
        $this->postJson('/reset', ['accounts' => ['c' => 1000, 'b from c' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        // The lines of these two have the same text in the book.
        $this->payout('A', [['sara', 100], ['sara', 100]], null, 'b from c')->assertOk();
        $this->payout('A from b', [['omid', 300]], null, 'c')->assertOk();
        $kept = $this->lines();

        PayoutLine::query()->delete();
        $fill = require database_path('migrations/2026_12_22_120100_fill_payout_lines_from_entries.php');
        $fill->up();
        $this->assertSame($kept, $this->lines());
        $fill->up();
        $this->assertSame($kept, $this->lines());

        $this->send('/payouts/cancel', ['payout' => 'A'])->assertOk();
        $this->getJson('/state')->assertExactJson(['accounts' => ['b from c' => 1000, 'c' => 700, 'omid' => 300, 'sara' => 0]]);
    }

    /** @return list<array<string, mixed>> */
    private function lines(): array
    {
        return PayoutLine::orderBy('id')->get(['payout_id', 'account', 'cents'])->toArray();
    }
}
