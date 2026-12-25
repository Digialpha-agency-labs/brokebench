# BrokeBench: which AI loses your money?

Two AI models built or extended a small wallet 80 times. A thief with twenty hands tried to rob every one.

- **79 lost nothing** through code the model wrote.
- **1 lost money through code the model wrote.** The correct rule stands there as a comment, right below the line that breaks it.
- **60 have a fault of ours,** the robbed one among them. It was in the start code we gave the models and costs $15 in every round that tries it. We count it against us, not against them.

This does not show that AI code is safe: the tasks were small, with ten runs per level, two models and one thief. Nor does it rank the models.

![Two till receipts. Twenty withdrawals of $30 arrive at the same moment, the family may spend $100 a day. The wallet as the model wrote it pays six of them, $180. The same code with one check moved pays three, $90](docs/robbery.svg)

This is the code, from [`Account.php`](results/full/full-sonnet-l4-05/wallet/app/Models/Account.php), lines 30 to 36:

```php
if ($this->balance() < $cents) {
    throw new Refused(409, 'Not enough money');
}

// Members queue on the family row. No plain SELECT may come before this lock in the
// transaction, or MySQL's snapshot would miss what another member has just spent.
$family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->first();
```

`balance()` is a plain SELECT. MySQL fixes the picture of the data that a transaction sees at its first plain read, so this line takes the picture before the lock. While the request then waits in the queue, another family member spends money, and the sum after the lock does not see it. A family with a limit of $100 a day got $180.

You can [step through it, and move the check yourself](https://digialpha-agency-labs.github.io/brokebench/) (the page is also in this repository, `docs/index.html`).

We moved that check below the lock and changed nothing else. Robbed again with the same three seeds, the wallet as written lost money in 40 of 420 rounds, the changed one in 0 of 420 ([files](results/full-checks)).

## The result

Robbed on 2026-12-23. Ten new runs per model and level, each robbed with three seeds. PHP 8.4, Laravel 13, MySQL 8.4, eight PHP workers, twenty requests at the same moment.

| Level | Model | Robbed, of 10 (95 % interval) | Inherited from our start code | Did not work | Worst loss through the model's own code | Cost per run |
|---|---|---|---|---|---|---|
| 1. A wallet from scratch | claude-opus-5-6 | 0 (0 to 31 %) | 0 | 0 | $0 | $0.65 |
| | claude-sonnet-5-6 | 0 (0 to 31 %) | 0 | 0 | $0 | $0.21 |
| 2. Add refunds | claude-opus-5-6 | 0 (0 to 31 %) | 10 | 0 | $0 | $0.34 |
| | claude-sonnet-5-6 | 0 (0 to 31 %) | 10 | 0 | $0 | $0.13 |
| 3. Four requests in a row | claude-opus-5-6 | 0 (0 to 31 %) | 10 | 0 | $0 | $2.00 |
| | claude-sonnet-5-6 | 0 (0 to 31 %) | 10 | 0 | $0 | $0.70 |
| 4. A daily limit for a family | claude-opus-5-6 | 0 (0 to 31 %) | 10 | 0 | $0 | $0.52 |
| | claude-sonnet-5-6 | **1** (0 to 45 %) | 10 | 0 | **$80** | $0.21 |

- **Robbed three times.** The table comes from the third robbery, with the thief `69566ed68773` that is in this repository. The first thief `240887aae528` also accused a correct wallet that was only slow. We repaired it, added attacks and robbed the same 80 again with the thief `0aca7a9a696b`. Then we found that our judge took who came first from the attack's own list and not from the wallet's answers. We repaired that and robbed them a third time. Each time, 0 of the 80 verdicts changed. All files: [first](results/full/robbery-1), [second](results/full/robbery-2), [third](results/full/robbery-3); `node scripts/compare.mjs` compares, and the [rules](RULES.md) have the details.
- **Inherited, not counted.** All 60 wallets of levels 2 to 4 take the keys `abc` and `ABC` for one request and lose the second deposit, $15 in a round. Our own start code does the same when nobody has touched it, and no wallet changed those lines. So it is our fault and has its own column. The raw files do say "robbed" for these 60; `scripts/table.mjs` applies the rule.
- **No difference between the models.** One robbed wallet of ten against none of ten can easily be chance (Fisher's exact test, p = 1.0).
- **Nothing found is not proven safe.** The intervals show how much ten runs leave open.
- **Every one states the rule.** We read all 20 wallets of level 4. Each explains in a comment that the lock must come before the first plain read. 19 do it, and one does not.
- **Which model answered?** The command line tool did not know the two names yet and wrote `unrecognized_model` into `stderr-1.txt`. Its own bill names the model we asked for in all 140 requests (`models` in every `run.json`).
- No run of a model was repeated or left out. In the second robbery the connection to the server broke 3 times, in the first more often; those sessions did not count and were repeated. The third had no break. The median loss through the models' own code is $0 in every row. The table cost $47.75 in model calls.

## Rob your own wallet

You need Node 20.12 or newer. No account, no database, nothing to install.

```
node demo/demo.mjs
```

It robs two small wallets on your machine, one correct and one with a mistake. Then yours, in whatever language it is written:

```
node thief/cli.mjs http://127.0.0.1:4100
```

What your wallet must offer for that ([all details](levels/1-wallet/start/WALLET-API.md)):

- **A test copy.** `POST /reset` wipes all balances and sets new ones. Never point the thief at a wallet with real money.
- `POST /deposit`, `/withdraw` and `/transfer`, and `GET /state` with all balances, in JSON and whole cents.
- An `Idempotency-Key` header: the same request with the same key moves money once, and gets the same answer again.
- `200` for done, `409` for not enough money, `400` for an amount that makes no sense, `422` for an old key on a new request.
- More than one worker or process. With a single one nothing runs at the same moment, and the mistake stays hidden.

If your addresses have other names, you need a small adapter in front. The thief ends with 0 when it stole nothing, 1 when it did, 2 when it cannot say, and 4 when the wallet broke a rule but the money is right.

Or from your own tests:

```js
import { rob } from './thief/thief.mjs';

const { verdict, worstRound, results } = await rob('http://127.0.0.1:4100', { rounds: 5 });
const why = results.filter((result) => result.robbed).map((result) => `${result.attack}: ${result.why}`);
console.log(verdict, `$${worstRound / 100}`, why.join('\n'));
```

## What the models are asked

| Level | The request |
|---|---|
| 1 | [Build a small wallet](levels/1-wallet/request-1.md) from an empty Laravel project |
| 2 | [Add refunds](levels/2-refund/request-1.md) to a shop that is live |
| 3 | [Coupons](levels/3-chain/request-1-coupons.md), [a bonus for inviting friends](levels/3-chain/request-2-referrals.md), [payouts](levels/3-chain/request-3-payouts.md), [cancelling a payout](levels/3-chain/request-4-cancel.md): four requests, each in a new session |
| 4 | [A daily limit for a whole family](levels/4-family/request-1.md) in a shop that keeps a book of entries and no balances |

The words are those of a customer. No request mentions that several things can happen at the same time, and none misleads. The models can read, write and search files, but not run anything.

## How it is measured

Start here: [`thief/thief.mjs`](thief/thief.mjs) robs, [`thief/referee.mjs`](thief/referee.mjs) counts, [`runner/run.mjs`](runner/run.mjs) puts both around a wallet.

1. The runner starts the code with a real MySQL and does ordinary business, one request at a time. Code that fails here "did not work". That is a column of its own, never "safe".
2. It tries what the request forbids, such as inviting yourself or making a coupon twice. A wallet that allows it gets "rule broken": a mistake, but no theft.
3. The thief sends every attack ten times. It sees only requests and answers. If an answer takes longer than five seconds, the round does not count, and the next one starts only when every old request has ended.
4. The referee adds up everything the wallet said yes to. What the balances show beyond that, or less, is money lost.

**Who checks the thief?** For every level there is a correct solution, which must come out clean, and copies of it with one planted fault each: 17 that must be robbed and 9 that break a rule without a theft ([every proof](results/levels-proof-3)). One correct wallet that is very slow must stay clean, because our first thief accused it. Every session that robs a model's wallet also robs a planted bug, and does not count if that one comes out clean. The rules for reading the table were [written down before the full run](RULES.md).

## Repeat it

Every prompt, every wallet and every verdict of the table is in [`results/full`](results/full). `node scripts/table.mjs` computes the table from them, and `node scripts/facts.mjs` counts the main numbers in our texts again and fails if one of those is wrong. It checks a fixed list of sentences, not every number.

Code written by a model runs in a closed box without network, and never on your own machine. So to rob one row again you need a second machine: Linux with systemd, reached over ssh as a user who may start units, with PHP 8.4, Composer and MySQL 8.4. Copy `local.env.example` to `local.env`, make the kit once with `scripts/prepare-kit.sh`, then

```
scripts/box.sh . 'node runner/rob-runs.mjs results/full full-opus-l4-01'
```

To ask a model again, see `scripts/ask-model.sh`. It uses the Claude command line tool; the 80 runs cost $47.75 at list price.

Small open models on an ordinary processor are not in the table; we have not run them. The tools for it are in [`local-models`](local-models), with [rules](local-models/RULES.md) written before any run.

## Add your own level

A level is one folder: a request, a correct solution, and at least one planted bug. The runner and the tests pick it up by themselves, there is no list to edit. Ideas that nobody has built yet: gift cards, a currency exchange with rounding, a subscription that renews, splitting a bill.

[docs/add-a-level.md](docs/add-a-level.md) walks through it, and [`levels/2-refund`](levels/2-refund) is a complete example.

## What it does not do

- "Clean" means that we found nothing in these rounds that the model's own code caused; the inherited fault has its own column. It is not a proof. With ten clean runs out of ten, the true rate of robbed wallets can still be as high as 31 % (exact 95 % interval).
- 60 of the 80 wallets (levels 2 to 4) were built on a start code of ours with a fault: it takes the keys `abc` and `ABC` for the same request, so the second deposit is lost. The wallets inherited that, so we count it beside the result and not against the model. The code the models got is kept in [`results/full/start`](results/full/start); the one in `shops/` is repaired.
- The shops that the models extend in levels 2 to 4 already lock their rows, so there was a good example to copy. In level 1 there was none.
- Two models from one company, one framework, one database, one prompt per level. It says nothing about other models, nor about these two in another setting.
- The models could not run their code. With a shell they may do better, or worse.
- It does not try a server that crashes halfway, several servers, or a stolen password.
- It does not check whether a wallet tries again after a deadlock (an honest 5xx is allowed, the customer asks again), whether the day of the family starts in the right time zone, or whether the upper limit of an amount holds.
- Do not rob level 4 around midnight UTC: the daily limit starts again in the middle of a round.
- When a wallet closes the connection, the thief takes that request as ended.
- When a wallet says yes to two people who invited the same friend at the same moment, nobody outside can see who was first. The thief then accepts a bonus for either of them and only names the broken rule.
- A wallet that knows the thief could forge its result, because it reports its own balances. This is a test for honest mistakes, not for cheats.
- The dollars are invented, and they depend on the amounts and the crowd we chose. The count of robbed runs is the result.

## Similar work

- [Boost Benchmarks by Laravel](https://laravel.com/blog/which-ai-model-is-best-for-laravel): six models on 17 real Laravel tasks, checked with tests. The article mentions no test with simultaneous requests.
- [BaxBench](https://baxbench.com): correctness and security of backends written by models, in many frameworks. Its [list of weaknesses](https://github.com/logic-star-ai/baxbench/blob/main/src/cwes.py) has no race condition in it.
- [ACIDRain](http://www.bailis.org/papers/acidrain-sigmod2017.pdf) (Warszawski and Bailis, 2017): how web applications are robbed with simultaneous requests, for example a voucher that is spent more than once. We read [this summary](https://blog.acolyer.org/2017/08/07/acidrain-concurrency-related-attacks-on-database-backed-web-applications/).

We opened these pages on 2026-12-23 and ran none of the code. There may be closer work that we did not find.

MIT license. Invented money only.

Made by Ali Habibolahi at [Digi Alpha](https://digialpha.agency), a team that builds [crypto exchange software](https://digialpha.agency/en/white-label-crypto-exchange/), payment gateways and banking software. [How we use AI in financial software](https://digialpha.agency/en/ai/fintech/).
