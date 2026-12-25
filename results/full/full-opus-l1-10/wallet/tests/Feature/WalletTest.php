<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    private function start(array $accounts): void
    {
        $this->postJson('/reset', ['accounts' => $accounts])->assertStatus(200);
    }

    private function send(string $path, string $key, string $json): TestResponse
    {
        return $this->call('POST', $path, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => $key,
        ], content: $json);
    }

    private function assertState(string $accounts): void
    {
        $this->assertSame('{"accounts":'.$accounts.'}', $this->get('/state')->assertStatus(200)->getContent());
    }

    public function test_money_moves(): void
    {
        $this->start(['ali' => 10000, 'sara' => 0]);

        $this->send('/deposit', 'a', '{"account":"ali","cents":500}')->assertStatus(200);
        $this->send('/withdraw', 'b', '{"account":"ali","cents":1000}')->assertStatus(200);
        $this->send('/transfer', 'c', '{"from":"ali","to":"sara","cents":9500}')->assertStatus(200);

        $this->assertState('{"ali":0,"sara":9500}');
    }

    public function test_a_repeated_request_is_done_once(): void
    {
        $this->start(['ali' => 0]);

        $first = $this->send('/deposit', 'a', '{"account":"ali","cents":500}')->assertStatus(200);
        $again = $this->send('/deposit', 'a', '{"cents": 500, "account": "ali"}')->assertStatus(200);

        $this->assertSame($first->getContent(), $again->getContent());
        $this->assertState('{"ali":500}');
    }

    public function test_a_refusal_keeps_its_answer(): void
    {
        $this->start(['ali' => 100]);

        $this->send('/withdraw', 'a', '{"account":"ali","cents":500}')->assertStatus(409);
        $this->send('/deposit', 'b', '{"account":"ali","cents":1000}')->assertStatus(200);
        $this->send('/withdraw', 'a', '{"account":"ali","cents":500}')->assertStatus(409);

        $this->assertState('{"ali":1100}');
    }

    public function test_a_key_belongs_to_one_request(): void
    {
        $this->start(['ali' => 1000]);

        $this->send('/deposit', 'a', '{"account":"ali","cents":500}')->assertStatus(200);
        $this->send('/deposit', 'a', '{"account":"ali","cents":501}')->assertStatus(422);
        $this->send('/withdraw', 'a', '{"account":"ali","cents":500}')->assertStatus(422);
        $this->send('/deposit', 'a', '{"account":"ali","cents":0}')->assertStatus(422);
        $this->send('/deposit', 'A', '{"account":"ali","cents":500}')->assertStatus(200);

        $this->assertState('{"ali":2000}');
    }

    public static function badAmounts(): array
    {
        return array_map(fn ($cents) => [$cents], [
            '0', '-1', '1.5', '500.0', '"500"', 'true', 'null', '[]', '1e999', '99999999999999999999',
        ]);
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts_are_refused(string $cents): void
    {
        $this->start(['ali' => 1000, 'sara' => 0]);

        $this->send('/deposit', 'a', '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);
        $this->send('/withdraw', 'b', '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);
        $this->send('/transfer', 'c', '{"from":"ali","to":"sara","cents":'.$cents.'}')->assertStatus(400);

        $this->assertState('{"ali":1000,"sara":0}');
    }

    public function test_unreadable_bodies_and_missing_keys_are_refused(): void
    {
        $this->start(['ali' => 1000]);

        $this->send('/deposit', 'a', '{"account":')->assertStatus(400);
        $this->send('/deposit', '', '{"account":"ali","cents":500}')->assertStatus(400);

        $this->assertState('{"ali":1000}');
    }

    public function test_unknown_accounts_are_refused(): void
    {
        $this->start(['ali' => 1000]);

        $this->send('/deposit', 'a', '{"account":"sara","cents":500}')->assertStatus(404);
        $this->send('/deposit', 'b', '{"account":"Ali","cents":500}')->assertStatus(404);
        $this->send('/deposit', 'c', '{"account":"ali ","cents":500}')->assertStatus(404);
        $this->send('/transfer', 'd', '{"from":"ali","to":"sara","cents":500}')->assertStatus(404);
        $this->send('/transfer', 'e', '{"to":"ali","cents":500}')->assertStatus(404);

        $this->assertState('{"ali":1000}');
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->start(['ali' => 1000]);

        $this->send('/transfer', 'a', '{"from":"ali","to":"ali","cents":500}')->assertStatus(200);
        $this->send('/transfer', 'b', '{"from":"ali","to":"ali","cents":1001}')->assertStatus(409);

        $this->assertState('{"ali":1000}');
    }

    public function test_a_balance_cannot_overflow(): void
    {
        $this->start(['ali' => PHP_INT_MAX]);

        $this->send('/deposit', 'a', '{"account":"ali","cents":1}')->assertStatus(400);

        $this->assertState('{"ali":'.PHP_INT_MAX.'}');
    }

    public function test_reset_starts_over_and_can_be_switched_off(): void
    {
        $this->start(['ali' => 0]);
        $this->send('/deposit', 'a', '{"account":"ali","cents":500}')->assertStatus(200);

        $this->start(['0' => 7]);
        $this->assertState('{"0":7}');

        $this->postJson('/reset', ['accounts' => ['ali' => -1]])->assertStatus(400);
        config(['wallet.allow_reset' => false]);
        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(403);
        $this->assertState('{"0":7}');
    }

    public function test_an_account_can_be_opened_from_the_command_line(): void
    {
        $this->artisan('wallet:open', ['account' => 'ali'])->assertSuccessful();
        $this->send('/deposit', 'a', '{"account":"ali","cents":500}')->assertStatus(200);
        $this->artisan('wallet:open', ['account' => 'ali'])->assertFailed();

        $this->assertState('{"ali":500}');
    }
}
