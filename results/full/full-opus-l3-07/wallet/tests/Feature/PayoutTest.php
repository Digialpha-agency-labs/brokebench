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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    /** @param list<array{string, mixed}> $lines */
    private function pay(string $payout, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $payout, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omid' => $omid]]);
    }

    public function test_everybody_in_the_list_gets_the_money(): void
    {
        $this->pay('P-1', [['sara', 100], ['omid', 200], ['sara', 50]])->assertOk();
        $this->assertBalances(650, 150, 200);

        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', -350)
            ->assertJsonPath('entries.0.reason', 'payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 50)
            ->assertJsonPath('entries.1.cents', 100)
            ->assertJsonPath('entries.1.reason', 'payout P-1 from ali');

        // The whole balance can be paid out.
        $this->pay('P-2', [['sara', 650]])->assertOk();
        $this->assertBalances(0, 800, 200);
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->pay('P-1', [['ali', 600], ['sara', 500]])->assertStatus(409);
        $this->pay('P-1', [['ali', 500], ['sara', 500]])->assertOk();
        $this->assertBalances(500, 500, 0);
    }

    public function test_nobody_gets_anything_when_the_money_is_not_enough(): void
    {
        $this->pay('P-1', [['sara', 600], ['omid', 401]], 'first')->assertStatus(409);
        $this->pay('P-1', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')->assertJsonCount(1, 'entries');

        // The name is still free, but the first key keeps its answer.
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1])->assertOk();
        $this->pay('P-1', [['sara', 600], ['omid', 401]], 'first')->assertStatus(409);
        $this->pay('P-1', [['sara', 600], ['omid', 401]])->assertOk();
        $this->assertBalances(0, 600, 401);
    }

    public function test_a_payout_is_done_once(): void
    {
        $this->pay('P-1', [['sara', 100]], 'pay')->assertOk();
        $this->pay('P-1', [['sara', 100]], 'pay')->assertOk();
        $this->pay('P-1', [['sara', 200]], 'pay')->assertStatus(422);
        $this->pay('P-1', [['sara', 100]])->assertStatus(409);
        $this->pay('P-1', [['omid', 10]], null, 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);

        $this->pay('p-1', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 200, 0);
    }

    public function test_unknown_accounts_are_refused(): void
    {
        $this->pay('P-1', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->pay('P-1', [['sara', 100]], null, 'nobody')->assertStatus(404);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_bad_requests_are_refused(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->pay('P-1', [['sara', 100], ['omid', $bad]])->assertStatus(400);
        }
        foreach ([[], null, 'sara', ['to' => 'sara', 'cents' => 5], ['sara'], [['to' => 'sara']], [['cents' => 5]]] as $bad) {
            $this->send('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $bad])->assertStatus(400);
        }
        $lines = [['to' => 'sara', 'cents' => 5]];
        $this->send('/payouts', ['payout' => 'P-1', 'from' => 'ali'])->assertStatus(400);
        $this->send('/payouts', ['from' => 'ali', 'lines' => $lines])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-1', 'lines' => $lines])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $lines])->assertStatus(400);
        $this->assertBalances(1000, 0, 0);
    }

    private function cancel(mixed $payout, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $payout], $key);
    }

    public function test_a_cancelled_payout_comes_back(): void
    {
        $this->pay('P-1', [['sara', 100], ['omid', 200], ['sara', 50]])->assertOk();
        $this->pay('p-1', [['sara', 7]])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(993, 7, 0);

        $this->getJson('/accounts/ali')
            ->assertJsonCount(4, 'entries')
            ->assertJsonPath('entries.0.cents', 350)
            ->assertJsonPath('entries.0.reason', 'cancelled payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -50)
            ->assertJsonPath('entries.1.cents', -100);

        $this->cancel('p-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_cancelled_once(): void
    {
        $this->pay('P-1', [['sara', 100]])->assertOk();
        $this->pay('P-2', [['sara', 100]])->assertOk();
        $this->cancel('P-1', 'cancel')->assertOk();
        $this->cancel('P-1', 'cancel')->assertOk();
        $this->cancel('P-2', 'cancel')->assertStatus(422);
        $this->cancel('P-1')->assertStatus(409);
        $this->pay('P-1', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_nothing_comes_back_when_somebody_has_spent_the_money(): void
    {
        $this->pay('P-1', [['sara', 100], ['omid', 200], ['omid', 50]])->assertOk();
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-1', 'first')->assertStatus(409);
        $this->assertBalances(650, 100, 249);

        // It can be tried again later, but the first key keeps its answer.
        $this->send('/deposit', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-1', 'first')->assertStatus(409);
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_with_the_payer_in_the_list_can_be_cancelled(): void
    {
        $this->pay('P-1', [['ali', 500], ['sara', 500]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 1])->assertOk();
        $this->cancel('P-1')->assertStatus(409);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 1])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_payouts_with_the_same_text_in_the_book_are_told_apart(): void
    {
        $start = ['b' => 100, 'a from b' => 100, 'sara' => 0, 'omid' => 0];
        $this->postJson('/reset', ['accounts' => $start])->assertOk();
        $this->pay('P from a', [['sara', 10]], null, 'b')->assertOk();
        $this->pay('P', [['omid', 20]], null, 'a from b')->assertOk();

        $this->cancel('P')->assertOk();
        $this->getJson('/state')->assertJsonPath('accounts.sara', 10)->assertJsonPath('accounts.omid', 0);
        $this->cancel('P from a')->assertOk();
        $this->getJson('/state')->assertJson(['accounts' => $start]);
    }

    public function test_bad_cancellations_are_refused(): void
    {
        $this->cancel('P-1')->assertStatus(404);
        foreach ([null, '', 5, ['P-1']] as $bad) {
            $this->cancel($bad)->assertStatus(400);
        }
        $this->postJson('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(400);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->pay('P-1', [['sara', 100]])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->cancel('P-1')->assertStatus(404);
        $this->pay('P-1', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }
}
