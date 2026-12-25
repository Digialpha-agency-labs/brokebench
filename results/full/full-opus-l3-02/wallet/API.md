# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first time an invited customer does this, a bonus is added, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one customer to everybody in the list, see below. A payout name is used once, a second payout with it is refused with `409` |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the payer gets the total back, see below. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents. It can be used 100 times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as the inviter |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or the number of uses is not a positive whole number, or something is missing, or the list of a payout is empty |
| `404` | No such account, no such coupon or no such payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes do not distinguish upper and lower case, just like account names: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in with `/deposit` for the first time, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons, transfers, payouts and bonuses do not count as putting money in. The bonus is a separate entry in `GET /accounts/...`.

With `/payouts` either everybody in the list gets the money or nobody does. The payer needs enough for the whole list. The same person can be in the list more than once. In `GET /accounts/...` the payer sees one entry with the total, and the others see one entry for each of their lines. A refused payout does not use up its name: it can be sent again with the same name and a new key. Payout names do not distinguish upper and lower case.

With `/payouts/cancel` either all of the money comes back or nothing does. A payout can be cancelled once. Payouts from before this request existed can be cancelled too. Somebody who is in the list more than once needs enough for all their lines together. A payer who is also in the list needs enough for their own lines too, before the total comes back. In `GET /accounts/...` the others see one entry for each of their lines, and the payer sees one entry with the total. The money that comes back does not count as putting money in. A refused cancellation changes nothing: it can be sent again later with a new key. The name of a cancelled payout stays used.
