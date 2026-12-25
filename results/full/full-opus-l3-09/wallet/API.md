# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list. Either everybody gets it or nobody does. Refused with `409` when there is not enough money for the whole list, or the payout name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | We take a payout back. Everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth `cents`. It can be used `uses` times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as `invited_by` |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or `uses` is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes do not distinguish upper and lower case: `spring` and `SPRING` are the same coupon. A code is at most 100 bytes long.

The same person can be in the list of a payout more than once. In `GET /accounts/...` the payer sees one entry with the total, and everybody in the list sees one entry per line. A payout name is at most 100 bytes long and distinguishes upper and lower case: `P-77a` and `P-77A` are two payouts. A refused payout does not use up its name: it can be sent again with a new key.

A payout from before cancelling existed can be cancelled too. In `GET /accounts/...` everybody in the list sees one more entry per line, and the payer one entry with the total. The original entries stay. Somebody who is in the list more than once needs enough money for all their lines together. A payer who is also in the list needs enough money for their own lines before the total comes back. A refused cancellation changes nothing: it can be sent again with a new key. A cancelled payout keeps its name: the name cannot be used for a new payout.

When an invited friend puts money in with `/deposit` for the first time, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons, transfers, payouts and the bonus itself do not count as putting money in. The bonus is a separate entry in `GET /accounts/...`.
