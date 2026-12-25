<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertOk();
    }

    private function send(string $path, array $body, string $key): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertOk();

        $this->assertBalances(10000, 300);
        $this->assertDatabaseHas('wallet_requests', ['from_account' => 'ali', 'to_account' => 'sara', 'cents' => 300]);
    }

    public function test_the_same_request_happens_only_once(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertOk();

        $this->assertBalances(10500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);

        $this->assertBalances(10000, 100);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertOk();

        $this->assertBalances(11000, 0);
    }

    public function test_the_whole_balance_can_be_spent_but_not_more(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10001], 'a')->assertStatus(409);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10000], 'b')->assertOk();

        $this->assertBalances(0, 10000);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(10000, 0);
    }

    public function test_unknown_accounts_are_refused(): void
    {
        $this->send('/deposit', ['account' => 'omar', 'cents' => 1], 'a')->assertNotFound();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omar', 'cents' => 1], 'b')->assertNotFound();
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'c')->assertNotFound();
        $this->send('/deposit', ['account' => ' ali', 'cents' => 1], 'd')->assertNotFound();
        $this->send('/deposit', ['cents' => 1], 'e')->assertNotFound();

        $this->assertBalances(10000, 0);
    }

    public static function badAmounts(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
            'fraction' => ['1.5'],
            'text' => ['"500"'],
            'boolean' => ['true'],
            'null' => ['null'],
            'list' => ['[500]'],
            'too large' => ['99999999999999999999'],
            'infinite' => ['1e999'],
            'more than fits' => [(string) PHP_INT_MAX],
            'broken JSON' => ['{'],
        ];
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts_are_refused(string $cents): void
    {
        $this->call('POST', '/deposit', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => 'a',
        ], content: '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_money_does_not_move_without_a_key(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_state_is_always_an_object(): void
    {
        $this->postJson('/reset', ['accounts' => (object) ['0' => 5, '1' => 6]])->assertOk();
        $this->assertSame('{"accounts":{"0":5,"1":6}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => (object) []])->assertOk();
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_not_available_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertNotFound();

        $this->assertBalances(10000, 0);
    }

    public function test_an_account_can_be_opened_from_the_command_line(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->artisan('wallet:open', ['account' => 'ali'])->assertFailed();

        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 10000, 'omar' => 0, 'sara' => 0]]);
    }
}
