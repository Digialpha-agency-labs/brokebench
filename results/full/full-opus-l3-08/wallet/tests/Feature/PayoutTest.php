<?php

namespace Tests\Feature;

use App\Models\Payout;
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
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
    }

    private function send(string $path, array $body, ?string $key = null): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key ?? 'test-'.++$this->keys]);
    }

    /** Each line is [to, cents]. */
    private function payout(string $name, array $lines, ?string $key = null, string $from = 'ali'): TestResponse
    {
        $lines = array_map(fn (array $line) => ['to' => $line[0], 'cents' => $line[1]], $lines);

        return $this->send('/payouts', ['payout' => $name, 'from' => $from, 'lines' => $lines], $key);
    }

    private function assertBalances(int $ali, int $sara, int $omar): void
    {
        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => $ali, 'omar' => $omar, 'sara' => $sara]]);
    }

    public function test_everybody_gets_the_money(): void
    {
        $this->payout('P-1', [['sara', 500], ['omar', 200], ['sara', 300]])->assertStatus(200);
        $this->assertBalances(0, 800, 200);

        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', -1000)->assertJsonPath('entries.0.reason', 'payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', 300)
            ->assertJsonPath('entries.1.cents', 500)
            ->assertJsonPath('entries.1.reason', 'payout P-1 from ali');
    }

    public function test_the_same_key_gets_the_same_answer(): void
    {
        $this->payout('P-1', [['sara', 100]], 'friday')->assertStatus(200);
        $this->payout('P-1', [['sara', 100]], 'friday')->assertStatus(200);
        $this->payout('P-1', [['sara', 101]], 'friday')->assertStatus(422);
        $this->assertBalances(900, 100, 0);
    }

    public function test_a_name_is_used_once(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->payout('P-1', [['omar', 10]], null, 'sara')->assertStatus(409);
        $this->assertBalances(900, 100, 0);
    }

    public function test_not_enough_money_for_the_whole_list(): void
    {
        $this->payout('P-1', [['sara', 600], ['omar', 401]])->assertStatus(409);
        $this->payout('P-1', [['sara', PHP_INT_MAX], ['omar', PHP_INT_MAX]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);

        // The refused attempts did not use up the name.
        $this->payout('P-1', [['sara', 600], ['omar', 400]])->assertStatus(200);
        $this->assertBalances(0, 600, 400);
    }

    public function test_the_payer_can_be_in_the_list(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->payout('P-2', [['ali', 601]])->assertStatus(409);
        $this->assertBalances(600, 400, 0);
    }

    public function test_unknown_accounts(): void
    {
        $this->payout('P-1', [['sara', 100], ['nobody', 100]])->assertStatus(404);
        $this->payout('P-1', [['sara', 100]], null, 'nobody')->assertStatus(404);
        $this->assertBalances(1000, 0, 0);
        $this->assertDatabaseCount('payouts', 0);
    }

    public function test_wrong_input(): void
    {
        foreach ([0, -1, 1.5, '5', null] as $wrong) {
            $this->payout('P-1', [['sara', 100], ['omar', $wrong]])->assertStatus(400);
        }
        $this->payout('P-1', [])->assertStatus(400);
        $this->payout('', [['sara', 100]])->assertStatus(400);
        $this->payout(str_repeat('x', 101), [['sara', 100]])->assertStatus(400);
        foreach ([null, 'sara', 5, ['sara'], [['cents' => 5]], [['to' => 'sara']], ['to' => 'sara', 'cents' => 5]] as $wrong) {
            $this->send('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => $wrong])->assertStatus(400);
        }
        $line = ['to' => 'sara', 'cents' => 5];
        $this->send('/payouts', ['from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->send('/payouts', ['payout' => 'P-1', 'lines' => [$line]])->assertStatus(400);
        $this->postJson('/payouts', ['payout' => 'P-1', 'from' => 'ali', 'lines' => [$line]])->assertStatus(400);
        $this->assertBalances(1000, 0, 0);
    }

    private function cancel(string $name, ?string $key = null): TestResponse
    {
        return $this->send('/payouts/cancel', ['payout' => $name], $key);
    }

    public function test_cancelling_returns_the_money_once(): void
    {
        $this->payout('P-1', [['sara', 500], ['omar', 200], ['sara', 300]])->assertStatus(200);
        $this->cancel('P-1', 'monday')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);

        $this->getJson('/accounts/ali')->assertJsonPath('entries.0.cents', 1000)->assertJsonPath('entries.0.reason', 'cancelled payout P-1');
        $this->getJson('/accounts/sara')
            ->assertJsonPath('entries.0.cents', -300)
            ->assertJsonPath('entries.1.cents', -500)
            ->assertJsonPath('entries.1.reason', 'cancelled payout P-1 from ali');

        $this->cancel('P-1', 'monday')->assertStatus(200);
        $this->cancel('P-1')->assertStatus(409);
        $this->payout('P-1', [['sara', 100]])->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_is_all_or_nothing(): void
    {
        $this->payout('P-1', [['sara', 500], ['omar', 200], ['omar', 100]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'omar', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(200, 500, 299);

        // The refused attempt does not count as cancelled.
        $this->send('/deposit', ['account' => 'omar', 'cents' => 1])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_when_the_payer_is_in_the_list(): void
    {
        $this->payout('P-1', [['ali', 600], ['sara', 400]])->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 600])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->assertBalances(400, 0, 0);
    }

    public function test_cancelling_a_payout_from_before_the_list_was_kept(): void
    {
        $this->payout('P-1', [['sara', 500], ['omar', 200], ['sara', 300]])->assertStatus(200);
        $this->payout('P-2', [['omar', 50]], null, 'sara')->assertStatus(200);
        Payout::query()->update(['lines' => null]);

        $this->cancel('P-2')->assertStatus(200);
        $this->cancel('P-1')->assertStatus(200);
        $this->cancel('P-1')->assertStatus(409);
        $this->assertBalances(1000, 0, 0);
    }

    public function test_cancelling_old_payouts_with_the_same_reason_in_the_book(): void
    {
        $this->postJson('/reset', ['accounts' => ['C' => 100, 'B from C' => 100, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->payout('A', [['sara', 30]], null, 'B from C')->assertStatus(200);
        $this->payout('A from B', [['omar', 40]], null, 'C')->assertStatus(200);
        Payout::query()->update(['lines' => null]);

        $this->cancel('A')->assertStatus(200);
        $this->getJson('/state')->assertJsonPath('accounts.sara', 0)->assertJsonPath('accounts.omar', 40);
        $this->cancel('A from B')->assertStatus(200);
        $this->getJson('/state')->assertJsonPath('accounts.omar', 0)->assertJsonPath('accounts.C', 100);
    }

    public function test_cancelling_with_wrong_input(): void
    {
        $this->cancel('P-1')->assertStatus(404);
        $this->cancel('')->assertStatus(400);
        $this->send('/payouts/cancel', [])->assertStatus(400);
        $this->postJson('/payouts/cancel', ['payout' => 'P-1'])->assertStatus(400);
    }

    public function test_reset_forgets_payouts(): void
    {
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->assertDatabaseCount('payouts', 0);
        $this->payout('P-1', [['sara', 100]])->assertStatus(200);
        $this->assertBalances(900, 100, 0);

        $this->cancel('P-1')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1000, 'sara' => 0, 'omar' => 0]])->assertStatus(200);
        $this->cancel('P-1')->assertStatus(404);
    }
}
