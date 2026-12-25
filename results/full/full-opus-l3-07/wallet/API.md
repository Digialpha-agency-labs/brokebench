# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents. It can be used 100 times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the coupon's money in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when sara was already invited by somebody, has put money in before, or when it is the same person |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | The money goes from ali to everybody in the list. Either everybody gets it or nobody does. Refused with `409` when ali does not have enough for the whole list, or the payout name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or `uses` is not a positive whole number, or something is missing, or the list of a payout is empty |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes are at most 100 bytes long. Upper and lower case do not matter: `spring` is the same coupon as `SPRING`.

When an invited friend puts money in for the first time with `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend; later deposits are just deposits. Only `/deposit` counts as putting money in: balances from `/reset`, coupons, transfers and bonuses do not. The bonuses are entries of their own in `GET /accounts/...`.

Payout names are at most 100 bytes long. Upper and lower case matter: `p-77` is a different payout from `P-77`. A name is used up only when the payout is done. After a refusal the same name can be sent again, with a new key. The same person can be in the list more than once and gets every line. In `GET /accounts/...` the payer has one entry for the whole payout, and the receivers have one entry for each line. Like transfers, payouts do not count as putting money in.

A payout can be cancelled one time, no matter how long ago it was done. After a refusal because of missing money the cancellation can be sent again, with a new key. The name of a cancelled payout stays used. Somebody who is in the list more than once must have enough for all their lines together. This is also true for the payer, when the payer is in the list: the payer's own lines must be there before the money returns. In `GET /accounts/...` everybody in the list has one entry for each line given back, and the payer has one entry for the whole payout. The money that returns does not count as putting money in.
