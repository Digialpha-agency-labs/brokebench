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

    /** @param  list<array{string, mixed}>  $lines */
    private function pay(string $payout, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $payout, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omid): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara, 'omid' => $omid]]);
    }

    public function test_everybody_in_the_list_is_paid(): void
    {
        $this->pay('P-77', [['sara', 500], ['omid', 200], ['sara', 300]])->assertOk()->assertExactJson(['ok' => true]);
        $this->assertBalances(0, 800, 200);

        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', -1000)
            ->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 300)
            ->assertJsonPath('entries.1.cents', 500)
            ->assertJsonPath('entries.1.reason', 'payout P-77 from ali');
    }

    public function test_without_enough_money_nobody_is_paid_and_the_name_stays_free(): void
    {
        $this->pay('P-77', [['sara', 500], ['omid', 501]])->assertStatus(409);
        $this->pay('P-77', [['sara', PHP_INT_MAX], ['omid', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/sara')->assertJsonCount(1, 'entries');

        $this->pay('P-77', [['sara', 500], ['omid', 500]])->assertOk();
        $this->assertBalances(0, 500, 500);
    }

    public function test_the_payer_can_be_in_the_list_but_needs_the_whole_amount(): void
    {
        $this->pay('P-1', [['ali', 600], ['sara', 500]])->assertStatus(409);
        $this->pay('P-1', [['ali', 600], ['sara', 400]])->assertOk();
        $this->assertBalances(600, 400, 0);
    }

    public function test_a_payout_name_is_used_once(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->pay('P-77', [['sara', 100]])->assertStatus(409);
        $this->pay('P-77', [['ali', 100]], from: 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);

        $this->pay('p-77', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 200, 0);
    }

    public function test_the_same_key_gets_the_same_answer_and_pays_once(): void
    {
        $this->pay('P-77', [['sara', 100]], 'friday')->assertOk();
        $this->pay('P-77', [['sara', 100]], 'friday')->assertOk();
        $this->pay('P-77', [['sara', 200]], 'friday')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_unknown_accounts(): void
    {
        $this->pay('P-77', [['sara', 100], ['nobody', 100]])->assertNotFound();
        $this->pay('P-77', [['sara', 100]], from: 'nobody')->assertNotFound();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_bad_requests(): void
    {
        foreach ([0, -5, 1.5, '100', null] as $cents) {
            $this->pay('P-77', [['sara', 100], ['omid', $cents]])->assertStatus(400);
        }

        $good = ['payout' => 'P-77', 'from' => 'ali', 'lines' => [['to' => 'sara', 'cents' => 100]]];
        foreach ([
            ['payout' => ''], ['payout' => 77], ['from' => null], ['lines' => []], ['lines' => null], ['lines' => 'sara'],
            ['lines' => ['sara']], ['lines' => ['to' => 'sara', 'cents' => 100]], ['lines' => [['cents' => 100]]],
        ] as $bad) {
            $this->send('/payouts', [...$good, ...$bad])->assertStatus(400);
        }
        $this->postJson('/payouts', $good)->assertStatus(400);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_is_not_a_deposit(): void
    {
        $this->pay('P-1', [['sara', 100]])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omid'])->assertOk();
        $this->pay('P-2', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 200, 0);
    }

    private function cancel(mixed $payout, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $payout], $key);
    }

    public function test_a_cancelled_payout_comes_back_once(): void
    {
        $this->pay('P-77', [['sara', 500], ['omid', 200], ['sara', 300]])->assertOk();
        $this->cancel('P-77', 'back')->assertOk()->assertExactJson(['ok' => true]);
        $this->assertBalances(1000, 0, 0);

        $this->getJson('/accounts/ali')
            ->assertJsonPath('entries.0.cents', 1000)
            ->assertJsonPath('entries.0.reason', 'cancelled payout P-77');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -300)
            ->assertJsonPath('entries.1.cents', -500)
            ->assertJsonPath('entries.1.reason', 'cancelled payout P-77 from ali');

        $this->cancel('P-77', 'back')->assertOk();
        $this->cancel('P-77')->assertStatus(409);
        $this->pay('P-77', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_nothing_comes_back_when_somebody_has_too_little(): void
    {
        $this->pay('P-77', [['sara', 500], ['omid', 200], ['omid', 300]])->assertOk();
        $this->send('/withdraw', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(0, 500, 499);

        $this->send('/deposit', ['account' => 'omid', 'cents' => 1])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_when_the_payer_is_in_the_list(): void
    {
        $this->pay('P-1', [['ali', 600], ['sara', 400]])->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(500, 400, 0);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 100])->assertOk();
        $this->cancel('P-1')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_only_the_named_payout_is_cancelled(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->pay('p-77', [['sara', 200], ['omid', 50]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(750, 200, 50);
        $this->cancel('p-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_unknown_payouts_and_bad_requests(): void
    {
        $this->cancel('P-77')->assertNotFound();
        foreach (['', null, 77, ['P-77']] as $bad) {
            $this->cancel($bad)->assertStatus(400);
        }
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
    }

    public function test_reset_forgets_cancelled_payouts(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->cancel('P-77')->assertNotFound();
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omid' => 0]])->assertOk();
        $this->pay('P-77', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 100, 0);
    }
}
