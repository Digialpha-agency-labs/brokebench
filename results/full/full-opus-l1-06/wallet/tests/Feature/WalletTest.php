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
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => $accounts]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertStatus(200);

        $this->assertBalances(['ali' => 10000, 'sara' => 300]);
    }

    public function test_the_same_request_is_done_once(): void
    {
        $body = ['account' => 'ali', 'cents' => 500];

        $first = $this->send('/deposit', $body, 'a')->assertStatus(200);
        $second = $this->send('/deposit', $body, 'a')->assertStatus(200);

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertBalances(['ali' => 10500, 'sara' => 0]);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 1], 'a')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 100]);
    }

    public function test_a_key_belongs_to_one_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => -1], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertStatus(200);

        $this->assertBalances(['ali' => 11000, 'sara' => 0]);
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused(mixed $cents): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], 'a')->assertStatus(400);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => $cents], 'b')->assertStatus(400);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => $cents], 'c')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public static function badAmounts(): array
    {
        return [[0], [-5], [1.5], ['500'], [true], [null], [[500]], [1e30]];
    }

    public function test_a_balance_cannot_overflow(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => PHP_INT_MAX], 'a')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_an_unknown_account_is_not_found(): void
    {
        $this->send('/deposit', ['account' => 'omar', 'cents' => 5], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 5], 'b')->assertStatus(404);
        $this->send('/deposit', ['account' => 'ali ', 'cents' => 5], 'c')->assertStatus(404);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'omar', 'cents' => 5], 'd')->assertStatus(404);
        $this->send('/withdraw', ['cents' => 5], 'e')->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_transfer_to_yourself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_key_is_required(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_numeric_names_and_an_empty_wallet(): void
    {
        $this->call('POST', '/reset', content: '{"accounts":{"0":5,"1":7}}')->assertOk();
        $this->send('/transfer', ['from' => '0', 'to' => '1', 'cents' => 5], 'a')->assertStatus(200);
        $this->assertSame('{"accounts":{"0":0,"1":12}}', $this->getJson('/state')->getContent());

        $this->call('POST', '/reset', content: '{"accounts":{}}')->assertOk();
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_does_not_exist_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_an_account_can_be_opened(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->artisan('wallet:open', ['account' => 'ali'])->assertFailed();

        $this->assertBalances(['ali' => 10000, 'omar' => 0, 'sara' => 0]);
    }
}
