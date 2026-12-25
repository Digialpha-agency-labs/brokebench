<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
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
        $this->getJson('/accounts/ali')->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-1');
        $this->getJson('/accounts/sara')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 300)->assertJsonPath('entries.0.reason', 'payout P-1 from ali')
            ->assertJsonPath('entries.1.cents', 500);
    }

    public function test_nobody_gets_money_when_there_is_not_enough_for_all(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->payout('P-1', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // The refused payouts did not use up the name.
        $this->payout('P-1', [['sara', 500], ['omid', 500]])->assertOk();
        $this->assertBalances(0, 500, 500);
    }

    public function test_a_name_is_used_once(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->payout('P-1', [['ali', 50]], from: 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-1', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-1', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-1', [['sara', 200]], 'friday')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_the_payer_can_be_in_the_list_but_needs_the_whole_amount(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 500]])->assertStatus(409);
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertOk();
        $this->assertBalances(600, 400, 0);
    }

    public function test_unknown_and_wrong_input(): void
    {
        $this->payout('P-1', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-1', [['sara', 100]], from: 'nobody')->assertStatus(404);
        $this->payout('P-1', [])->assertStatus(400);
        foreach ([null, 0, -1, 1.5, '5'] as $cents) {
            $this->payout('P-1', [['sara', 100], ['omid', $cents]])->assertStatus(400);
        }

        $line = ['to' => 'sara', 'cents' => 100];
        $this->send('/payouts', ['from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-1', 'lines' => [$line]])->assertStatus(400);
        foreach ([null, 'sara', $line, ['sara'], [['cents' => 100]], [['to' => 'sara']]] as $lines) {
            $this->send('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);
        }
        $this->postJson('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => [$line]])->assertStatus(400);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_not_a_deposit(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertOk();
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(900, 700, 500);
    }

    private function cancel(string $name, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $name], $key);
    }

    public function test_a_cancelled_payout_gives_all_the_money_back(): void
    {
        $this->payout('P-1', [['sara', 500], ['omid', 200], ['sara', 300]])->assertOk();
        $this->cancel('P-1')->assertOk();

        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'cancelled payout P-1');
        $this->getJson('/accounts/sara')->assertJsonCount(5, 'entries')
            ->assertJsonPath('entries.0.cents', -300)->assertJsonPath('entries.1.cents', -500);
    }

    public function test_a_payout_is_cancelled_once_and_its_name_stays_used(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->payout('P-2', [['sara', 100]])->assertOk();
        $this->cancel('P-1', 'monday')->assertOk();
        $this->cancel('P-1', 'monday')->assertOk();
        $this->cancel('P-2', 'monday')->assertStatus(422);
        $this->cancel('P-1')->assertStatus(409);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_nothing_comes_back_when_somebody_has_not_enough(): void
    {
        $this->payout('P-1', [['omid', 200], ['sara', 500], ['sara', 300]])->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1])->assertOk();
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(0, 799, 200);

        // The refused cancel did not count.
        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancel_with_the_payer_in_the_list(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancel_does_not_mix_up_payouts_with_the_same_reason(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'B from ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        // Both write "payout A from B from ali" in the book.
        $this->payout('A', [['sara', 100]], from: 'B from ali')->assertOk();
        $this->payout('A from B', [['omid', 100]])->assertOk();

        $this->cancel('A from B')->assertOk();
        $this->getJson('/state')->assertJsonPath('accounts.ali', 1000)
            ->assertJsonPath('accounts.sara', 100)->assertJsonPath('accounts.omid', 0);
        $this->cancel('A')->assertOk();
        $this->getJson('/state')->assertJsonPath('accounts.sara', 0);
    }

    public function test_cancel_unknown_and_wrong_input(): void
    {
        $this->cancel('P-1')->assertStatus(404);
        $this->send('/payouts/cancel', [])->assertStatus(400);
        $this->send('/payouts/cancel', ['payout' => 77])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(400);
    }

    public function test_reset_forgets_cancelled_payouts(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();

        $this->cancel('P-1')->assertStatus(404);
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();

        $this->payout('P-1', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);
    }
}
