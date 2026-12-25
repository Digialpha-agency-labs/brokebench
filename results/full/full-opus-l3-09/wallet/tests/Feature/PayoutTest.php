<?php

namespace Tests\Feature;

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
        $this->reset();
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    /** @param  list<array{string, mixed}>  $lines */
    private function payout(string $name, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $name, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omid' => $omid, 'sara' => $sara]]);
    }

    public function test_everybody_gets_the_money_and_it_is_written_in_the_book(): void
    {
        $this->payout('P-77', [['sara', 300], ['omid', 500], ['sara', 200]])->assertOk();

        $this->assertBalances(0, 500, 500);
        $this->getJson('/accounts/ali')
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.cents', -1000)
            ->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 200)
            ->assertJsonPath('entries.1.cents', 300)
            ->assertJsonPath('entries.1.reason', 'payout P-77 from ali');
    }

    public function test_nobody_gets_anything_without_enough_money_for_all(): void
    {
        $this->payout('P-77', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->payout('P-77', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // The refused payout did not use up the name.
        $this->payout('P-77', [['sara', 500], ['omid', 500]])->assertOk();
        $this->assertBalances(0, 500, 500);
    }

    public function test_a_name_is_used_once(): void
    {
        $this->payout('P-77a', [['sara', 100]])->assertOk();
        $this->payout('P-77a', [['sara', 100]])->assertStatus(409);
        $this->send('/deposit', ['account' => 'omid', 'cents' => 100])->assertOk();
        $this->payout('P-77a', [['sara', 100]], from: 'omid')->assertStatus(409);
        $this->payout('P-77A', [['sara', 100]])->assertOk();

        $this->assertBalances(800, 200, 100);
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->payout('P-77', [['ali', 400], ['sara', 600]])->assertOk();
        $this->assertBalances(400, 600, 0);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-77', [['sara', 100]], 'again')->assertOk();
        $this->payout('P-77', [['sara', 100]], 'again')->assertOk();
        $this->payout('P-77', [['sara', 200]], 'again')->assertStatus(422);

        $this->assertBalances(900, 100, 0);
    }

    public function test_unknown_accounts(): void
    {
        $this->payout('P-77', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-77', [['sara', 100]], from: 'nobody')->assertStatus(404);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_bad_requests(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->payout('P-77', [['sara', 100], ['omid', $bad]])->assertStatus(400);
        }
        foreach ([[], null, 'sara', ['to' => 'sara', 'cents' => 100], ['sara'], [['to' => 'sara']], [['cents' => 100]]] as $bad) {
            $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $bad])->assertStatus(400);
        }
        $lines = [['to' => 'sara', 'cents' => 100]];
        $this->send('/payouts', ['from' => 'ali', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali'])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_not_putting_money_in(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertOk();
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);
    }

    private function cancel(string $name, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $name], $key);
    }

    public function test_cancelling_returns_the_money_and_is_written_in_the_book(): void
    {
        $this->payout('P-77', [['sara', 300], ['omid', 500], ['sara', 200]])->assertOk();
        $this->cancel('P-77')->assertOk();

        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')
            ->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 1000)
            ->assertJsonPath('entries.0.reason', 'cancelled payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonCount(5, 'entries')
            ->assertJsonPath('entries.0.cents', -200)
            ->assertJsonPath('entries.1.cents', -300)
            ->assertJsonPath('entries.1.reason', 'cancelled payout P-77 from ali');
    }

    public function test_a_payout_is_cancelled_once_and_keeps_its_name(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->payout('P-78', [['sara', 100]])->assertOk();
        $this->cancel('P-77', 'again')->assertOk();
        $this->cancel('P-77', 'again')->assertOk();
        $this->cancel('P-78', 'again')->assertStatus(422);
        $this->cancel('P-77')->assertStatus(409);
        $this->payout('P-77', [['sara', 100]])->assertStatus(409);

        $this->assertBalances(900, 100, 0);
    }

    public function test_nothing_comes_back_when_somebody_has_spent_it(): void
    {
        $this->payout('P-77', [['sara', 300], ['omid', 300], ['omid', 200]])->assertOk();
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(200, 300, 499);

        // The refused cancellation did not mark the payout.
        $this->send('/deposit', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_only_the_named_payout_is_cancelled(): void
    {
        $this->payout('P-77a', [['sara', 100]])->assertOk();
        $this->payout('P-77A', [['omid', 100]])->assertOk();
        $this->payout('P-77', [['omid', 50]])->assertOk();
        $this->cancel('P-77A')->assertOk();
        $this->assertBalances(850, 100, 50);
    }

    public function test_the_payer_in_the_list_can_cancel(): void
    {
        $this->payout('P-77', [['ali', 400], ['sara', 600]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_unknown_payouts_and_bad_requests(): void
    {
        $this->cancel('P-77')->assertStatus(404);
        $this->send('/payouts/cancel', [])->assertStatus(400);
        $this->send('/payouts/cancel', ['payout' => 77])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
    }

    public function test_reset_forgets_cancellations(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->reset();
        $this->cancel('P-77')->assertStatus(404);
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->reset();
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);
    }
}
