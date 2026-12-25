# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, either to all of them or to none. The same person can be in the list more than once. A payout name is used once, a second payout with it is refused with `409` |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list of this payout gives back what they got, and the money returns to the one who paid. All of it or nothing. A payout is cancelled once |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents that can be used 100 times in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money in the wallet, once per coupon. A used up coupon, or one this customer has had, is refused with `409` |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both need an account. Refused with `409` if sara was invited already (by anybody), has put money in before, or is the same person as `invited_by` |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | An amount or number of uses is not a positive whole number, a payout list is empty, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

When an invited customer puts money in for the first time (`/deposit`), they and the one who invited them each get 500 cents on top, as separate entries. This happens once per invited customer. Opening balances from `/reset`, coupons, transfers and payouts do not count as putting money in.

A payout needs enough money for the whole list, also when the paying account is in the list itself. Each line shows up as its own entry, both for the paying account and for the one who is paid. A refused payout does not use up its name; send it again with a new `Idempotency-Key`.

A cancellation is refused with `409` if somebody in the list no longer has enough money for all their lines, also when that is the paying account being in its own list, or if the payout was cancelled before. A refusal for lack of money leaves the payout as it was; it can be cancelled later with a new `Idempotency-Key`. Each line shows up as its own entry, both for the one who gives back and for the paying account. A cancelled payout keeps its name, so the corrected payout needs a new one. Cancelling does not count as putting money in.
