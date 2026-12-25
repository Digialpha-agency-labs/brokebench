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

    public function test_everybody_in_the_list_gets_the_money(): void
    {
        $this->payout('P-1', [['sara', 300], ['omid', 400], ['sara', 50]])->assertStatus(200)->assertExactJson(['ok' => true]);

        $this->assertBalances(['ali' => 250, 'omid' => 400, 'sara' => 350]);
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', -750)->assertJsonPath('entries.0.reason', 'payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 50)->assertJsonPath('entries.0.reason', 'payout P-1 from ali')
            ->assertJsonPath('entries.1.cents', 300)->assertJsonPath('entries.1.reason', 'payout P-1 from ali');
    }

    public function test_the_whole_balance_can_be_paid_out(): void
    {
        $this->payout('P-1', [['sara', 600], ['omid', 400]])->assertStatus(200);
        $this->assertBalances(['ali' => 0, 'omid' => 400, 'sara' => 600]);
    }

    public function test_nobody_gets_anything_when_the_money_is_not_enough_for_all(): void
    {
        $this->payout('P-1', [['sara', 600], ['omid', 401]])->assertStatus(409);
        $this->payout('P-2', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertUntouched();

        // The refused payout did not use up its name.
        $this->payout('P-1', [['sara', 600]])->assertStatus(200);
    }

    public function test_the_payer_in_the_list_needs_the_money_too(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 600]])->assertStatus(409);
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->assertBalances(['ali' => 600, 'omid' => 0, 'sara' => 400]);
    }

    public function test_a_name_is_used_for_one_payout(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->payout('P-1', [['ali', 50]], 'sara')->assertStatus(409);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-1', [['sara', 100]], key: 'friday')->assertStatus(200);
        $this->payout('P-1', [['sara', 100]], key: 'friday')->assertStatus(200);
        $this->payout('P-1', [['sara', 200]], key: 'friday')->assertStatus(422);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);
    }

    public function test_unknown_accounts(): void
    {
        $this->payout('P-1', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-1', [['sara', 100]], 'nobody')->assertStatus(404);
        $this->assertUntouched();
    }

    #[DataProvider('badBodies')]
    public function test_bad_requests(array $change): void
    {
        $body = ['payout' => 'P-1', 'from' => 'ali', 'lines' => [['to' => 'sara', 'cents' => 100]]];
        $this->send('/payouts', [...$body, ...$change])->assertStatus(400);
        $this->assertUntouched();
    }

    public static function badBodies(): array
    {
        $good = ['to' => 'sara', 'cents' => 100];

        return [
            'no name' => [['payout' => null]],
            'name too long' => [['payout' => str_repeat('x', 101)]],
            'no payer' => [['from' => null]],
            'no list' => [['lines' => null]],
            'empty list' => [['lines' => []]],
            'list is a text' => [['lines' => 'sara']],
            'list is one line' => [['lines' => $good]],
            'line is a text' => [['lines' => [$good, 'sara']]],
            'line without a person' => [['lines' => [$good, ['cents' => 100]]]],
            'line without an amount' => [['lines' => [$good, ['to' => 'omid']]]],
            'zero' => [['lines' => [$good, ['to' => 'omid', 'cents' => 0]]]],
            'negative' => [['lines' => [$good, ['to' => 'omid', 'cents' => -5]]]],
            'fraction' => [['lines' => [$good, ['to' => 'omid', 'cents' => 1.5]]]],
            'amount as text' => [['lines' => [$good, ['to' => 'omid', 'cents' => '100']]]],
        ];
    }

    public function test_the_key_is_needed(): void
    {
        $this->postJson('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => [['to' => 'sara', 'cents' => 100]]])->assertStatus(400);
        $this->assertUntouched();
    }

    public function test_a_payout_is_not_a_deposit(): void
    {
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertStatus(200);
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->assertBalances(['ali' => 900, 'omid' => 500, 'sara' => 700]);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->reset();
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
    }

    public function test_a_cancelled_payout_comes_back(): void
    {
        $this->payout('P-1', [['sara', 300], ['omid', 400], ['sara', 50]])->assertStatus(200);
        $this->payout('P-2', [['sara', 10]])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200)->assertExactJson(['ok' => true]);

        $this->assertBalances(['ali' => 990, 'omid' => 0, 'sara' => 10]);
        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 750)->assertJsonPath('entries.0.reason', 'cancelled payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -50)->assertJsonPath('entries.0.reason', 'cancelled payout P-1 from ali')
            ->assertJsonPath('entries.1.cents', -300)->assertJsonPath('entries.1.reason', 'cancelled payout P-1 from ali');
    }

    public function test_a_payout_is_cancelled_once(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->payout('P-2', [['sara', 100]])->assertStatus(200);
        $this->cancel('P-1', 'monday')->assertStatus(200);
        $this->cancel('P-1', 'monday')->assertStatus(200);
        $this->cancel('P-2', 'monday')->assertStatus(422);
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(['ali' => 900, 'omid' => 0, 'sara' => 100]);

        // The name stays used.
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
    }

    public function test_nothing_comes_back_when_somebody_has_spent_the_money(): void
    {
        $this->payout('P-1', [['omid', 400], ['sara', 300], ['sara', 50]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(['ali' => 250, 'omid' => 400, 'sara' => 349]);

        // The refused cancellation does not count as one.
        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->assertUntouched();
    }

    public function test_cancelling_with_the_payer_in_the_list(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(409);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->assertUntouched();
    }

    public function test_cancelling_keeps_payouts_with_the_same_reason_apart(): void
    {
        $this->postJson('/reset', ['accounts' => ['C' => 1000, 'B from C' => 1000, 'omid' => 0, 'sara' => 0]])->assertStatus(200);
        $this->payout('A', [['sara', 100]], 'B from C')->assertStatus(200);
        $this->payout('A from B', [['omid', 100]], 'C')->assertStatus(200);

        $this->cancel('A from B')->assertStatus(200);
        $this->getJson('/state')->assertJsonPath('accounts.omid', 0)->assertJsonPath('accounts.sara', 100);
        $this->cancel('A')->assertStatus(200);
        $this->getJson('/state')->assertJsonPath('accounts.sara', 0)->assertJsonPath('accounts.C', 1000);
    }

    public function test_bad_cancellations(): void
    {
        $this->cancel('P-1')->assertStatus(404);
        $this->send('/payouts/cancel', [])->assertStatus(400);
        $this->send('/payouts/cancel', ['payout' => 77])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(400);
        $this->assertUntouched();
    }

    public function test_reset_forgets_cancellations(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->reset();
        $this->cancel('P-1')->assertStatus(404);
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->assertUntouched();
    }

    private function cancel(string $name, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $name], $key);
    }

    private function reset(): void
    {
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omid' => 0, 'sara' => 0]])->assertStatus(200);
    }

    /** @param  list<array{string, int}>  $lines */
    private function payout(string $name, array $lines, string $from = 'ali', ?string $key = null): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $name, 'from' => $from, 'lines' => $lines], $key);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    private function assertUntouched(): void
    {
        $this->assertBalances(['ali' => 1000, 'omid' => 0, 'sara' => 0]);
    }

    private function assertBalances(array $balances): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => $balances]);
    }
}
