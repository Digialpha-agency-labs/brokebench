# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one customer to everybody in the list, all of it or nothing. A customer can be in the list more than once. A payout name is used for one payout, a second one is refused with `409` |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Take a payout back: everybody in the list gives back what they got, and the money returns to the one who paid. All of it or nothing. A payout is cancelled once |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | A new coupon worth 500 cents, to be used 100 times in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the coupon's money, once per customer. `409` if the coupon is used up or this customer has had it, `404` if the coupon or the customer is unknown |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Write down that ali invited sara. `409` if sara was invited already, has put money in before, or both are the same customer, `404` if one of the two is unknown |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or number of uses is not a positive whole number, or something is missing (a text longer than 100 bytes counts as missing) |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes ignore upper and lower case: `spring` and `SPRING` are the same coupon.

Payout names ignore upper and lower case too: `p-77` and `P-77` are the same name. A refused payout does not use up its name, so it can be sent again with a new key, for example after a deposit.

`/payouts` answers `409` when the sender does not have the sum of all lines (what they pay to themselves does not count towards it) or the name was used before, `404` if the sender or anyone in the list is unknown, and `400` if the list is empty or missing, a line has no `to`, or an amount is not a positive whole number.

`/payouts/cancel` answers `409` when somebody in the list no longer has enough money or the payout was cancelled before, `404` if the payout is unknown (a refused payout counts as unknown) and `400` if `payout` is missing. If the sender is in the list too, they must still have what they paid to themselves. A refused cancel can be sent again with a new key. A cancelled payout keeps its name, it cannot be used for a new payout.

When an invited customer puts money in with `/deposit` for the first time, they and whoever invited them each get 500 cents on top. This happens once per invited customer. Opening balances from `/reset`, coupons, transfers and bonuses do not count as putting money in.
