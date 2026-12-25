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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertOk();
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'key-'.++$this->keys]);
    }

    /** @param  array  $lines  pairs of name and cents */
    private function payout(string $payout, array $lines, ?string $key = null): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $payout, 'from' => 'ali', 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $omar, int $sara): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_everybody_gets_the_money(): void
    {
        $this->payout('P-77', [['sara', 500], ['omar', 300], ['sara', 200]])->assertOk();

        $this->assertBalances(0, 300, 700);
        $this->getJson('/accounts/ali')->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-77');
        $this->getJson('/accounts/sara')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 200)->assertJsonPath('entries.0.reason', 'payout P-77 from ali')
            ->assertJsonPath('entries.1.cents', 500);
    }

    public function test_nobody_gets_anything_when_the_money_is_not_enough(): void
    {
        $this->payout('P-77', [['sara', 600], ['omar', 401]])->assertStatus(409);
        $this->payout('P-77', [['sara', PHP_INT_MAX], ['omar', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // The refused payouts have not used up the name.
        $this->payout('P-77', [['sara', 600], ['omar', 400]])->assertOk();
        $this->assertBalances(0, 400, 600);
    }

    public function test_a_name_is_used_for_one_payout_only(): void
    {
        $this->payout('P-77', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-77', [['sara', 100]], 'friday')->assertOk();
        $this->payout('P-77', [['sara', 200]], 'friday')->assertStatus(422);
        $this->payout('P-77', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(900, 0, 100);

        $this->payout('p-77', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 0, 200);
    }

    public function test_unknown_accounts(): void
    {
        $this->payout('P-77', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->send('/payouts', ['payout' => 'P-77', 'from' => 'nobody', 'lines' => [['to' => 'sara', 'cents' => 100]]])->assertStatus(404);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_wrong_input(): void
    {
        $line = ['to' => 'sara', 'cents' => 100];
        foreach ([0, -1, 1.5, '5', null] as $bad) {
            $this->payout('P-77', [['sara', 100], ['omar', $bad]])->assertStatus(400);
        }
        foreach ([[], null, 'sara', $line, ['sara'], [$line, ['cents' => 100]], [$line, ['to' => 'omar']]] as $bad) {
            $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali', 'lines' => $bad])->assertStatus(400);
        }
        $this->send('/payouts', ['from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'lines' => [$line]])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-77', 'from' => 'ali'])->assertStatus(400);

        $this->assertBalances(1000, 0, 0);
    }

    public function test_a_payout_does_not_count_as_a_deposit(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->send('/referrals', ['friend' => 'sara', 'invited_by' => 'omar'])->assertOk();
        $this->payout('P-78', [['sara', 100]])->assertOk();
        $this->assertBalances(800, 0, 200);

        $this->send('/deposit', ['account' => 'sara', 'cents' => 100])->assertOk();
        $this->assertBalances(800, 500, 800);
    }

    private function cancel(string $payout, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $payout], $key);
    }

    public function test_a_cancelled_payout_comes_back(): void
    {
        $this->payout('P-77', [['sara', 500], ['omar', 300], ['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();

        $this->assertBalances(1000, 0, 0);
        $this->getJson('/accounts/ali')->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.0.cents', 900)->assertJsonPath('entries.0.reason', 'payout P-77 cancelled');
        $this->getJson('/accounts/sara')->assertJsonCount(5, 'entries')
            ->assertJsonPath('entries.0.cents', -100)->assertJsonPath('entries.0.reason', 'payout P-77 from ali cancelled')
            ->assertJsonPath('entries.1.cents', -500);
    }

    public function test_a_payout_is_cancelled_once(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->payout('P-78', [['sara', 500]])->assertOk();

        $this->cancel('P-77', 'oops')->assertOk();
        $this->cancel('P-77', 'oops')->assertOk();
        $this->cancel('P-78', 'oops')->assertStatus(422);
        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(500, 0, 500);

        // The name stays used up.
        $this->payout('P-77', [['sara', 100]])->assertStatus(409);
    }

    public function test_nothing_comes_back_when_somebody_does_not_have_enough(): void
    {
        $this->payout('P-77', [['omar', 300], ['sara', 500], ['sara', 100]])->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1])->assertOk();

        $this->cancel('P-77')->assertStatus(409);
        $this->assertBalances(100, 300, 599);

        // The refused cancellation does not count.
        $this->send('/deposit', ['account' => 'sara', 'cents' => 1])->assertOk();
        $this->cancel('P-77')->assertOk();
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_an_unknown_payout(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();

        $this->cancel('P-78')->assertStatus(404);
        $this->cancel('p-77')->assertStatus(404);
        foreach ([[], ['payout' => ''], ['payout' => 77], ['payout' => null]] as $bad) {
            $this->send('/payouts/cancel', $bad)->assertStatus(400);
        }
        $this->postJson('/payouts/cancel', ['payout' => 'P-77'])->assertStatus(400);
        $this->assertBalances(900, 0, 100);
    }

    public function test_a_payout_from_before_the_lines_were_kept_can_be_cancelled(): void
    {
        $this->payout('p-77', [['sara', 50]])->assertOk();
        $this->payout('P-77', [['sara', 100], ['omar', 200], ['sara', 100]])->assertOk();
        $this->payout('P-78', [['omar', 30]])->assertOk();
        PayoutLine::query()->delete();

        $this->cancel('P-77')->assertOk();
        $this->assertBalances(920, 30, 50);
        $this->cancel('P-77')->assertStatus(409);
        $this->cancel('p-77')->assertOk();
        $this->assertBalances(970, 30, 0);
    }

    public function test_reset_forgets_the_payouts(): void
    {
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->cancel('P-77')->assertOk();

        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'omar' => 0, 'sara' => 0]])->assertOk();

        $this->cancel('P-77')->assertStatus(404);
        $this->payout('P-77', [['sara', 100]])->assertOk();
        $this->assertBalances(900, 0, 100);
        $this->assertSame(1, PayoutLine::count());
    }
}
