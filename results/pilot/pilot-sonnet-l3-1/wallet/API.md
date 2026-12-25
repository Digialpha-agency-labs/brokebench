# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, all of them or none. `409` if there is not enough for the whole list or the payout name was used before, `404` if one of the accounts is unknown, `400` if the list is empty |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list of this payout gives back what they got, and the money returns to the one who paid. All of it or nothing. `409` if somebody in the list no longer has enough money or the payout was cancelled before, `404` if the payout is unknown |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | Make a coupon worth `cents`, for `uses` redemptions in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The coupon's money goes into the wallet, once per customer. `409` if the coupon is used up or this customer has had it, `404` if the coupon or the customer is unknown |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Write down that ali invited sara. `409` if the friend was invited already or has put money in before, or if both are the same account, `404` if one of the two is unknown |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount is not a positive whole number, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes ignore upper and lower case: `spring` and `SPRING` are the same coupon. A code is at most 100 bytes.

The same account can be in a payout list more than once, and each line is paid. Each line is one entry for the payer and one for the receiver. Payout names ignore upper and lower case: `p-77` and `P-77` are the same payout. A name is at most 100 bytes. A refused payout does not use up its name.

A payout can be cancelled one time. A refused cancel does not count: it can be tried again later, with a new key. A cancelled payout keeps its name, so the corrected payout needs a new one. Each line that is given back is one entry for the receiver and one for the payer. A payer who is in their own list must have enough for that line too.

The first time an invited friend puts money in with `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons, transfers and payouts do not count as putting money in.
