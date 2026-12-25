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

    private function assertBalances(array $accounts): void
    {
        $this->assertSame(['accounts' => $accounts], $this->getJson('/state')->assertOk()->json());
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertOk();

        $this->assertBalances(['ali' => 10000, 'sara' => 300]);
    }

    public function test_a_repeated_request_is_done_once(): void
    {
        $first = $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $second = $this->send('/deposit', ['cents' => 500, 'account' => 'ali'], 'a')->assertOk();

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertBalances(['ali' => 10500, 'sara' => 0]);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 5], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 50], 'b')->assertOk();
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 5], 'a')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 50]);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertOk();

        $this->assertBalances(['ali' => 11000, 'sara' => 0]);
    }

    public function test_a_transfer_that_is_refused_moves_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10001], 'a')->assertStatus(409);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'b')->assertNotFound();
        $this->send('/transfer', ['to' => 'sara', 'cents' => 1], 'c')->assertNotFound();

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500], 'a')->assertOk();
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    #[DataProvider('invalidAmounts')]
    public function test_an_invalid_amount_is_refused(string $cents): void
    {
        foreach (['/deposit', '/withdraw'] as $path) {
            $this->call('POST', $path, server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => $path,
            ], content: '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);
        }

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public static function invalidAmounts(): array
    {
        return array_map(
            fn (string $cents): array => [$cents],
            ['0', '-1', '1.5', '"500"', 'null', 'true', '[]', '99999999999999999999', '1e999'],
        );
    }

    public function test_a_balance_never_grows_beyond_what_can_be_counted_exactly(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => PHP_INT_MAX], 'a')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_account_names_are_exact(): void
    {
        foreach (['Ali', 'ali ', 'nobody'] as $name) {
            $this->send('/deposit', ['account' => $name, 'cents' => 1], "key-$name")->assertNotFound();
        }
    }

    public function test_a_missing_key_is_refused(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_state_is_always_an_object(): void
    {
        $this->postJson('/reset', ['accounts' => (object) ['0' => 5]])->assertOk();
        $this->send('/deposit', ['account' => '0', 'cents' => 1], 'a')->assertOk();
        $this->assertSame('{"accounts":{"0":6}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => []])->assertOk();
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => []])->assertForbidden();

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_an_account_can_be_opened_from_the_command_line(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->artisan('wallet:open', ['account' => 'ali'])->assertFailed();

        $this->assertBalances(['ali' => 10000, 'omar' => 0, 'sara' => 0]);
    }
}
