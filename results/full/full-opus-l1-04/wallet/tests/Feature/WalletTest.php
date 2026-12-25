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

    private function assertBalances(array $accounts): void
    {
        $this->assertSame(['accounts' => $accounts], $this->getJson('/state')->assertStatus(200)->json());
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertStatus(200);

        $this->assertBalances(['ali' => 10000, 'sara' => 300]);
    }

    public function test_a_repeated_request_counts_once(): void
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

    public function test_an_unknown_account_stays_unknown_for_the_same_key(): void
    {
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'a')->assertStatus(404);
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'b')->assertStatus(200);

        $this->assertBalances(['ali' => 10000, 'omar' => 100, 'sara' => 0]);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertStatus(200);

        $this->assertBalances(['ali' => 11000, 'sara' => 0]);
    }

    public function test_a_failed_transfer_moves_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10001], 'a')->assertStatus(409);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omar', 'cents' => 1], 'b')->assertStatus(404);
        $this->send('/transfer', ['from' => 'omar', 'to' => 'ali', 'cents' => 1], 'c')->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10000], 'a')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_account_names_are_taken_literally(): void
    {
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 1], 'b')->assertStatus(404);
    }

    public static function badAmounts(): array
    {
        return array_map(
            fn (string $json) => [$json],
            ['0', '-5', '1.5', '"500"', 'true', 'null', '[]', '{}', '9223372036854775808', '1e400', '9223372036854775807'],
        );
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

    public function test_a_key_is_required(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_reset_can_be_switched_off(): void
    {
        config(['wallet.allow_reset' => false]);

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(403);
        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_an_empty_wallet_is_an_object(): void
    {
        $this->postJson('/reset', ['accounts' => []])->assertStatus(200);

        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }
}
