# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first deposit of an invited friend also brings a bonus, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth `cents`. It can be used `uses` times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as the inviter |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | ali pays everybody in the list, or nobody. Refused with `409` when ali does not have enough for the whole list, or the payout name was used before. See below |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got and ali gets the whole amount back, or nothing moves. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before. See below |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or the number of uses is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, no such coupon or no such payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes do not depend on upper or lower case: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in for the first time with `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend, later deposits are just deposits. Balances from `/reset`, coupons, transfers, payouts and bonuses do not count as putting money in. The bonuses are entries of their own in `GET /accounts/...`.

The same person can be in the list of a payout more than once and then gets every amount. In `GET /accounts/...` the payer sees one entry with the total, and the others see one entry for each of their lines. A payout name is used up only when the payout is done: after a refused payout the same name can be sent again, with a new key. Payout names do not depend on upper or lower case: `p-77` and `P-77` are the same payout.

A payout can be cancelled once, also when it was made before cancelling existed. Somebody who is in the list more than once must have enough for all of their lines together. A payer who is in their own list must also still have what they got there. After a refused cancel you can try again later, with a new key. The name of a cancelled payout stays used: to pay the right people, send a new payout with a new name. In `GET /accounts/...` the payer sees one entry with the total, and the others see one entry for each of their lines, all with the reason `cancelled payout P-77`.
