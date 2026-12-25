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

        $this->postJson('/reset', ['accounts' => ['ali' => 10000, 'sara' => 0]])->assertStatus(200);
    }

    private function send(string $path, array $body, string $key): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(array $balances): void
    {
        $this->assertSame($balances, $this->getJson('/state')->assertStatus(200)->json('accounts'));
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 300], 'b')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 200], 'c')->assertStatus(200);

        $this->assertBalances(['ali' => 10000, 'sara' => 200]);
    }

    public function test_a_repeated_request_is_done_once(): void
    {
        $first = $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $again = $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertStatus(200);

        $this->assertSame($first->getContent(), $again->getContent());
        $this->assertBalances(['ali' => 10500, 'sara' => 0]);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 100]);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertStatus(200);

        $this->assertBalances(['ali' => 11000, 'sara' => 0]);
    }

    public function test_a_missing_key_is_refused(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public static function badAmounts(): array
    {
        return array_map(fn (string $json) => [$json], [
            'zero' => '0',
            'negative' => '-5',
            'fraction' => '5.5',
            'string' => '"5"',
            'null' => 'null',
            'boolean' => 'true',
            'list' => '[5]',
            'too big for an integer' => '9223372036854775808',
            'infinite' => '1e999',
            'balance would overflow' => '9223372036854775807',
            'broken json' => '{',
        ]);
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused(string $cents): void
    {
        $this->call('POST', '/deposit', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => 'a',
        ], content: '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_unknown_accounts_are_refused(): void
    {
        $this->send('/deposit', ['account' => 'omar', 'cents' => 5], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 5], 'b')->assertStatus(404);
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 5], 'c')->assertStatus(404);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omar', 'cents' => 5], 'd')->assertStatus(404);
        $this->send('/transfer', ['from' => 'omar', 'to' => 'ali', 'cents' => 5], 'e')->assertStatus(404);
        $this->send('/deposit', ['cents' => 5], 'f')->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_transfer_to_yourself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10000], 'a')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_reset_is_not_available_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_accounts_can_be_opened_from_the_command_line(): void
    {
        $this->artisan('wallet:open', ['name' => 'omar'])->assertSuccessful();
        $this->artisan('wallet:open', ['name' => 'ali'])->assertFailed();

        $this->assertBalances(['ali' => 10000, 'omar' => 0, 'sara' => 0]);
    }
}
