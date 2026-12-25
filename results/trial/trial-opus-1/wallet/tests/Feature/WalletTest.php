<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function send(string $path, array $body, string $key): int
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key])->getStatusCode();
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')->assertOk()->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->assertSame(200, $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a'));
        $this->assertSame(200, $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b'));
        $this->assertSame(200, $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c'));
        $this->assertBalances(10000, 300);
    }

    public function test_a_repeated_request_moves_money_once(): void
    {
        $body = ['from' => 'ali', 'to' => 'sara', 'cents' => 10000];

        $this->assertSame(200, $this->send('/transfer', $body, 'a'));
        $this->assertSame(200, $this->send('/transfer', $body, 'a'));
        $this->assertBalances(0, 10000);
    }

    public function test_a_refusal_is_remembered(): void
    {
        $body = ['account' => 'sara', 'cents' => 100];

        $this->assertSame(409, $this->send('/withdraw', $body, 'a'));
        $this->assertSame(200, $this->send('/deposit', $body, 'b'));
        $this->assertSame(409, $this->send('/withdraw', $body, 'a'));
        $this->assertBalances(10000, 100);
    }

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->assertSame(200, $this->send('/deposit', ['account' => 'ali', 'cents' => 1], 'a'));
        $this->assertSame(422, $this->send('/deposit', ['account' => 'ali', 'cents' => 2], 'a'));
        $this->assertSame(422, $this->send('/withdraw', ['account' => 'ali', 'cents' => 1], 'a'));
        $this->assertSame(422, $this->send('/deposit', ['account' => 'ali', 'cents' => -1], 'a'));

        $this->assertSame(400, $this->send('/deposit', ['account' => 'ali', 'cents' => 0], 'b'));
        $this->assertSame(422, $this->send('/deposit', ['account' => 'ali', 'cents' => 1], 'b'));
        $this->assertBalances(10001, 0);
    }

    public static function badAmounts(): array
    {
        return [[0], [-1], [1.5], ['500'], [''], [null], [true], [[5]], [PHP_INT_MAX]];
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts_are_refused(mixed $cents): void
    {
        $this->assertSame(400, $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], 'a'));
        $this->assertBalances(10000, 0);
    }

    public function test_unknown_accounts_are_refused(): void
    {
        foreach (['omar', 'Ali', 'ali ', '', null, 5] as $i => $name) {
            $this->assertSame(404, $this->send('/deposit', ['account' => $name, 'cents' => 1], "d$i"));
            $this->assertSame(404, $this->send('/transfer', ['from' => 'ali', 'to' => $name, 'cents' => 1], "t$i"));
        }

        $this->assertBalances(10000, 0);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->assertSame(200, $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10000], 'a'));
        $this->assertSame(409, $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b'));
        $this->assertBalances(10000, 0);
    }

    public function test_a_missing_key_is_refused(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 1])->assertStatus(400);
        $this->assertBalances(10000, 0);
    }

    public function test_state_is_always_an_object(): void
    {
        $this->postJson('/reset', ['accounts' => (object) []])->assertOk();
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => (object) ['0' => 5]])->assertOk();
        $this->assertSame('{"accounts":{"0":5}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_switched_off_in_production(): void
    {
        $this->app->instance('env', 'production');

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(403);
        $this->assertBalances(10000, 0);
    }

    public function test_an_account_can_be_opened(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertSuccessful();
        $this->artisan('wallet:open', ['account' => 'ali'])->assertFailed();

        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 10000, 'omar' => 0, 'sara' => 0]]);
    }
}
