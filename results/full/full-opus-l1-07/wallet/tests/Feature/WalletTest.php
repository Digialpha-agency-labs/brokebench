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

    public function test_a_key_cannot_be_used_for_a_different_request(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/deposit', ['account' => 'ali', 'cents' => 501], 'a')->assertStatus(422);
        $this->send('/withdraw', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(422);
        $this->send('/deposit', ['account' => 'ali', 'cents' => -1], 'a')->assertStatus(422);

        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->assertBalances(10500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);
        $this->send('/deposit', ['account' => 'sara', 'cents' => 100], 'b')->assertStatus(200);
        $this->send('/withdraw', ['account' => 'sara', 'cents' => 100], 'a')->assertStatus(409);

        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'c')->assertStatus(404);
        $this->artisan('wallet:open', ['name' => 'omar'])->assertExitCode(0);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'c')->assertStatus(404);
        $this->send('/deposit', ['account' => 'omar', 'cents' => 100], 'd')->assertStatus(200);

        $this->getJson('/state')->assertExactJson(['accounts' => ['ali' => 10000, 'omar' => 100, 'sara' => 100]]);
    }

    public function test_an_account_can_be_emptied_but_not_overdrawn(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10001], 'a')->assertStatus(409);
        $this->assertBalances(10000, 0);

        $this->send('/transfer', ['from' => 'ali', 'to' => 'sara', 'cents' => 10000], 'b')->assertStatus(200);
        $this->assertBalances(0, 10000);
    }

    public function test_a_transfer_to_yourself_changes_nothing(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->send('/transfer', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001], 'b')->assertStatus(409);

        $this->assertBalances(10000, 0);
    }

    public function test_unknown_accounts(): void
    {
        $this->send('/transfer', ['from' => 'ali', 'to' => 'nobody', 'cents' => 1], 'a')->assertStatus(404);
        $this->send('/transfer', ['from' => 'nobody', 'to' => 'ali', 'cents' => 1], 'b')->assertStatus(404);
        $this->send('/deposit', ['account' => 'Ali', 'cents' => 1], 'c')->assertStatus(404);
        $this->send('/deposit', ['account' => ' ali', 'cents' => 1], 'd')->assertStatus(404);
        $this->send('/deposit', ['cents' => 1], 'e')->assertStatus(404);

        $this->assertBalances(10000, 0);
    }

    public static function badAmounts(): array
    {
        return array_map(fn (string $json) => [$json], [
            '0', '-5', '1.5', '"500"', 'null', 'true', '[]', '{}', '1e999', '99999999999999999999', 'oops', (string) PHP_INT_MAX,
        ]);
    }

    #[DataProvider('badAmounts')]
    public function test_bad_amounts(string $cents): void
    {
        foreach (range(1, 2) as $attempt) {
            $this->call('POST', '/deposit', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => 'a',
            ], '{"account":"ali","cents":'.$cents.'}')->assertStatus(400);
        }

        $this->assertBalances(10000, 0);
    }

    public function test_the_key_is_required(): void
    {
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_reset_starts_over(): void
    {
        $this->send('/deposit', ['account' => 'ali', 'cents' => 500], 'a')->assertStatus(200);
        $this->postJson('/reset', ['accounts' => ['0' => 7]])->assertStatus(200);
        $this->assertSame('{"accounts":{"0":7}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => []])->assertStatus(200);
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_off_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => []])->assertStatus(403);
        $this->assertBalances(10000, 0);
    }
}
