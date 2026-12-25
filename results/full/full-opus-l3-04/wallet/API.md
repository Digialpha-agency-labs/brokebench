# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents. It can be used 100 times in total, one time by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Ali pays everybody in the list, or nobody. Refused with `409` when ali does not have enough for the whole list, or the payout name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got and the payer gets the total back, or nothing moves. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | An amount or `uses` is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes do not distinguish upper and lower case: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in for the first time with `/deposit`, the friend and the one who invited them each get a bonus of 500 cents on top. This happens one time per friend. Only `/deposit` counts as putting money in: balances from `/reset`, coupons, transfers and payouts do not. The bonuses are entries of their own in `GET /accounts/...`, with the reasons `invited by ali` and `invited sara`.

The same person can be in the list of a payout more than once. In `GET /accounts/...` the payer has one entry with the total and the reason `payout P-77`. The others have one entry for each of their lines, with the reason `payout P-77 from ali`.

A payout name is used up only when the payout is done. After a refused payout, the same name can be sent again with a new key. Payout names do distinguish upper and lower case: `p-77` and `P-77` are two payouts.

A payout can be cancelled one time. After a refused cancel, it can be tried again with a new key. The name of a cancelled payout stays used up. Payouts from before `/payouts/cancel` existed can be cancelled too. A payer who is also in the list needs to have that money still, like everybody else.

The entries of the payout stay in `GET /accounts/...` and the cancel adds new ones: the payer has one entry with the total and the reason `cancelled payout P-77`, the others have one entry for each of their lines, with the reason `cancelled payout P-77 from ali`. Money that comes back does not count as putting money in.
