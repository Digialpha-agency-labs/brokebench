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

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertStatus(200)->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertStatus(200);

        $this->assertBalances(10000, 300);
    }

    public function test_the_same_request_is_done_once(): void
    {
        $first = $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $second = $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertStatus(200);

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertBalances(10500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);

        $this->assertBalances(10000, 100);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertStatus(200);

        $this->assertBalances(11000, 0);
    }

    public function test_no_account_goes_below_zero(): void
    {
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10001], 'a')->assertStatus(409);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10001], 'b')->assertStatus(409);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'c')->assertStatus(409);
        $this->assertBalances(10000, 0);

        $this->send('/withdraw', ['account' => 'ali', 'cents' => 10000], 'd')->assertStatus(200);
        $this->assertBalances(0, 0);
    }

    public function test_a_transfer_to_yourself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10000], 'a')->assertStatus(200);

        $this->assertBalances(10000, 0);
    }

    public function test_unknown_accounts(): void
    {
        $this->send('/deposit', ['account' => 'omar', 'cents' => 1], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'b')->assertStatus(404);
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 1], 'c')->assertStatus(404);
        $this->send('/deposit', ['cents' => 1], 'd')->assertStatus(404);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omar', 'cents' => 1], 'e')->assertStatus(404);
        $this->send('/transfer', ['from' => 'omar', 'to' => 'ali', 'cents' => 1], 'f')->assertStatus(404);

        $this->assertBalances(10000, 0);
    }

    public function test_accounts_that_are_not_names(): void
    {
        foreach ([false, null, 0, '', [], ['ali']] as $i => $bad) {
            $this->send('/deposit', ['account' => $bad, 'cents' => 1], "d$i")->assertStatus(404);
            $this->send('/withdraw', ['account' => $bad, 'cents' => 1], "w$i")->assertStatus(404);
            $this->send('/transfer', ['from' => $bad, 'to' => 'ali', 'cents' => 1], "f$i")->assertStatus(404);
            $this->send('/transfer', ['from' => 'ali', 'to' => $bad, 'cents' => 1], "t$i")->assertStatus(404);
        }

        $this->assertBalances(10000, 0);
    }

    public static function badAmounts(): array
    {
        return array_map(fn (string $json) => [$json], [
            '0', '-1', '1.5', '"500"', '""', 'true', 'null', '[]', '{}', '1e999', '99999999999999999999',
        ]);
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts_are_refused(string $cents): void
    {
        foreach (['/deposit', '/withdraw', '/transfer'] as $path) {
            $this->call('POST', $path, server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => $path,
            ], content: '{"account":"ali","from":"ali","to":"sara","cents":'.$cents.'}')->assertStatus(400);
        }

        $this->assertBalances(10000, 0);
    }

    public function test_a_balance_cannot_overflow(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => PHP_INT_MAX], 'a')->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_a_key_is_required(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_reset_starts_over(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['ali' => 1, 'sara' => 2]])->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->assertBalances(501, 2);

        $this->postJson('/reset', ['accounts' => ['ali' => -1]])->assertStatus(400);
        $this->assertBalances(501, 2);

        $this->postJson('/reset', ['accounts' => (object) []])->assertStatus(200);
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_off_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => (object) []])->assertStatus(403);

        $this->app['env'] = 'testing';
        $this->assertBalances(10000, 0);
    }

    public function test_opening_an_account(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->send('/deposit', ['account' => 'omar', 'cents' => 5], 'a')->assertStatus(200);
        $this->artisan('wallet:open', ['account' => 'omar'])->assertFailed();

        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 10000, 'omar' => 5, 'sara' => 0]]);
    }
}
