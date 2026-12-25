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

    private function send(string $path, string $key, array $body): TestResponse
    {
        return $this->postJson($path, $body, ['Idempotency-Key' => $key]);
    }

    private function assertBalances(int $ali, int $sara): void
    {
        $this->getJson('/state')
            ->assertOk()
            ->assertExactJson(['accounts' => ['ali' => $ali, 'sara' => $sara]]);
    }

    public function test_money_moves(): void
    {
        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => 500])->assertStatus(200);
        $this->send('/withdraw', 'k2', ['account' => 'ali', 'cents' => 200])->assertStatus(200);
        $this->send('/transfer', 'k3', ['from' => 'ali', 'to' => 'sara', 'cents' => 300])->assertStatus(200);

        $this->assertBalances(10000, 300);
    }

    public function test_a_repeated_request_is_done_once(): void
    {
        $first = $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => 500])->assertStatus(200);
        $second = $this->send('/deposit', 'k1', ['cents' => 500, 'account' => 'ali'])->assertStatus(200);

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertBalances(10500, 0);
    }

    public function test_a_refusal_stays_a_refusal(): void
    {
        $this->send('/withdraw', 'k1', ['account' => 'sara', 'cents' => 100])->assertStatus(409);
        $this->send('/deposit', 'k2', ['account' => 'sara', 'cents' => 100])->assertStatus(200);
        $this->send('/withdraw', 'k1', ['account' => 'sara', 'cents' => 100])->assertStatus(409);

        $this->assertBalances(10000, 100);
    }

    public function test_a_key_belongs_to_one_request(): void
    {
        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => 500])->assertStatus(200);

        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => 501])->assertStatus(422);
        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => '500'])->assertStatus(422);
        $this->send('/deposit', 'k1', ['account' => 'sara', 'cents' => 500])->assertStatus(422);
        $this->send('/withdraw', 'k1', ['account' => 'ali', 'cents' => 500])->assertStatus(422);
        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => 500])->assertStatus(200);

        $this->assertBalances(10500, 0);
    }

    public function test_keys_and_names_are_compared_exactly(): void
    {
        $this->send('/deposit', 'key', ['account' => 'ali', 'cents' => 1])->assertStatus(200);
        $this->send('/deposit', 'KEY', ['account' => 'ali', 'cents' => 2])->assertStatus(200);
        $this->send('/deposit', 'k1', ['account' => 'Ali', 'cents' => 4])->assertStatus(404);
        $this->send('/deposit', 'k2', ['account' => 'ali ', 'cents' => 4])->assertStatus(404);

        $this->assertBalances(10003, 0);
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused(string $cents): void
    {
        foreach (['/deposit', '/withdraw', '/transfer'] as $path) {
            $this->call('POST', $path, server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => 'bad'.$path,
            ], content: '{"account":"ali","from":"ali","to":"sara","cents":'.$cents.'}')->assertStatus(400);
        }

        $this->assertBalances(10000, 0);
    }

    public static function badAmounts(): array
    {
        return array_map(
            fn (string $cents) => [$cents],
            ['0', '-1', '1.5', '"500"', 'true', 'null', '[]', '99999999999999999999', '1e400'],
        );
    }

    public function test_a_missing_amount_key_or_body_is_refused(): void
    {
        $this->send('/deposit', 'k1', ['account' => 'ali'])->assertStatus(400);
        $this->postJson('/deposit', ['account' => 'ali', 'cents' => 500])->assertStatus(400);
        $this->call('POST', '/deposit', server: ['HTTP_IDEMPOTENCY_KEY' => 'k2'], content: '{"acc')->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_an_unknown_account_is_refused(): void
    {
        $this->send('/deposit', 'k1', ['account' => 'omar', 'cents' => 500])->assertStatus(404);
        $this->send('/withdraw', 'k2', ['cents' => 500])->assertStatus(404);
        $this->send('/transfer', 'k3', ['from' => 'ali', 'to' => 'omar', 'cents' => 500])->assertStatus(404);
        $this->send('/transfer', 'k4', ['from' => 'omar', 'to' => 'ali', 'cents' => 500])->assertStatus(404);

        $this->assertBalances(10000, 0);
    }

    public function test_a_transfer_to_the_same_account_changes_nothing(): void
    {
        $this->send('/transfer', 'k1', ['from' => 'ali', 'to' => 'ali', 'cents' => 10000])->assertStatus(200);
        $this->send('/transfer', 'k2', ['from' => 'ali', 'to' => 'ali', 'cents' => 10001])->assertStatus(409);

        $this->assertBalances(10000, 0);
    }

    public function test_an_account_cannot_overflow(): void
    {
        $this->send('/deposit', 'k1', ['account' => 'ali', 'cents' => PHP_INT_MAX])->assertStatus(400);

        $this->assertBalances(10000, 0);
    }

    public function test_accounts_are_always_a_json_object(): void
    {
        $this->postJson('/reset', ['accounts' => (object) ['0' => 5]])->assertOk();
        $this->assertSame('{"accounts":{"0":5}}', $this->getJson('/state')->getContent());

        $this->postJson('/reset', ['accounts' => []])->assertOk();
        $this->assertSame('{"accounts":{}}', $this->getJson('/state')->getContent());
    }

    public function test_reset_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/reset', ['accounts' => []])->assertStatus(403);

        $this->assertBalances(10000, 0);
    }
}
