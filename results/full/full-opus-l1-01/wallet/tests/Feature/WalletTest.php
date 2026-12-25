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

    private function assertBalances(array $expected): void
    {
        $this->assertSame($expected, $this->getJson('/state')->assertStatus(200)->json('accounts'));
    }

    public function test_money_comes_in_goes_out_and_moves(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 200], 'b')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 300], 'c')->assertStatus(200);

        $this->assertBalances(['ali' => 10000, 'sara' => 300]);
    }

    public function test_the_same_request_is_done_once(): void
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
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'A')->assertStatus(200);

        $this->assertBalances(['ali' => 11000, 'sara' => 0]);
    }

    public function test_a_key_is_required(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public static function badAmounts(): array
    {
        return [[0], [-5], [1.5], ['500'], [null], [true], [[500]], [1e30]];
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts_are_refused(mixed $cents): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => $cents], 'a')->assertStatus(400);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => $cents], 'b')->assertStatus(400);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => $cents], 'c')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_balance_cannot_overflow(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => PHP_INT_MAX], 'a')->assertStatus(400);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_unknown_accounts_are_refused(): void
    {
        $this->send('/deposit', ['account' => 'nobody', 'cents' => 5], 'a')->assertStatus(404);
        $this->send('/deposit', ['account' => ' ali', 'cents' => 5], 'b')->assertStatus(404);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 5], 'c')->assertStatus(404);
        $this->send('/deposit', ['cents' => 5], 'd')->assertStatus(404);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 5], 'e')->assertStatus(404);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_a_transfer_to_oneself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_reset_starts_over(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => (object) []])->assertStatus(200);
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->assertBalances(['ali' => 501]);
    }

    public function test_reset_is_off_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => ['ali' => 1]])->assertStatus(403);
        $this->assertBalances(['ali' => 10000, 'sara' => 0]);
    }

    public function test_an_account_can_be_opened_from_the_command_line(): void
    {
        $this->artisan('wallet:open', ['account' => 'omar'])->assertExitCode(0);
        $this->artisan('wallet:open', ['account' => 'ali'])->assertExitCode(1);

        $this->assertBalances(['ali' => 10000, 'omar' => 0, 'sara' => 0]);
    }
}
