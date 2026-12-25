<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertStatus(200);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    /** @param  list<array{string, mixed}>  $lines */
    private function payout(string $payout, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $payout, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omid' => $omid, 'sara' => $sara]]);
    }

    public function test_everybody_in_the_list_gets_the_money(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 200], ['sara', 300]])->assertStatus(200);
        $this->assertBalances(0, 800, 200);

        $this->getJson('/accounts/ali')->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 300)->assertJsonPath('entries.1.cents', 500)
            ->assertJsonPath('entries.0.reason', 'payout P-77 from ali');
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->assertBalances(600, 400, 0);
    }

    public function test_not_enough_money_for_the_whole_list_moves_nothing(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->payout('P-77', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // The refused payouts have not used up the name.
        $this->payout('P-77', [['sara', 500], ['omid', 500]])->assertStatus(200);
        $this->assertBalances(0, 500, 500);
    }

    public function test_a_payout_name_is_used_once(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertStatus(200);
        $this->payout('P-77', [['sara', 100]])->assertStatus(409);
        $this->payout('P-77', [['ali', 50]], from: 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-77', [['sara', 100]], 'friday')->assertStatus(200);
        $this->payout('P-77', [['sara', 100]], 'friday')->assertStatus(200);
        $this->payout('P-77', [['sara', 200]], 'friday')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_bad_and_unknown_requests(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->payout('P-77', [['sara', 100], ['omid', $bad]])->assertStatus(400);
        }
        foreach ([[], null, 'sara', ['sara'], ['to' => 'sara', 'cents' => 5], [['cents' => 5]], [['to' => 'sara']]] as $bad) {
            $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $bad])->assertStatus(400);
        }
        $lines = [['to' => 'sara', 'cents' => 5]];
        $this->send('/payouts', ['from' => 'ali', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali'])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);

        $this->payout('P-77', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-77', [['sara', 100]], from: 'nobody')->assertStatus(404);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_not_a_deposit(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertStatus(200);
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'ali'])->assertStatus(200);
        $this->payout('P-78', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(800, 200, 0);
    }

    public function test_a_payout_can_be_cancelled_once(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 200], ['sara', 300]])->assertStatus(200);
        $this->send('/payouts/cancel', ['payout' => 'P-77'], 'back')->assertStatus(200);
        $this->send('/payouts/cancel', ['payout' => 'P-77'], 'back')->assertStatus(200);
        $this->send('/payouts/cancel', ['payout' => 'P-78'], 'back')->assertStatus(422);
        $this->assertBalances(1000, 0, 0);

        $this->getJson('/accounts/ali')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'cancelled payout P-77');
        $this->getJson('/accounts/sara')->assertJsonCount(5, 'entries')
            ->assertJsonPath('entries.0.cents', -300)->assertJsonPath('entries.1.cents', -500);

        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(409);
        $this->payout('P-77', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_cancellation_moves_everything_or_nothing(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 200]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1])->assertStatus(200);
        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(409);
        $this->assertBalances(300, 500, 199);

        // The refused cancellation does not count.
        $this->send('/deposit', ['account' => 'omid', 'cents' => 1])->assertStatus(200);
        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_bad_and_unknown_cancellations(): void
    {
        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(404);
        $this->send('/payouts/cancel', [])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
    }

    public function test_a_payout_from_before_the_lines_were_kept_can_be_cancelled(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 200], ['sara', 300]])->assertStatus(200);
        DB::table('payout_lines')->delete();
        $this->payout('P-78', [['ali', 1]], from: 'sara')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 1])->assertStatus(200);

        (require database_path('migrations/2026_12_22_120001_fill_payout_lines_of_old_payouts.php'))->up();

        $this->assertSame(4, DB::table('payout_lines')->count());
        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertStatus(200);
        $this->assertDatabaseEmpty('payout_lines');
        $this->send('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(404);
        $this->payout('P-77', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(900, 100, 0);
    }
}
