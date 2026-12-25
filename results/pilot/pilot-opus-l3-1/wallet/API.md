# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first time for an invited friend, there is a bonus on top, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from ali to everybody in the list. Either everybody gets it or nobody does. Refused with `409` when ali does not have enough for the whole list, or the payout name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. Refused with `409` when somebody in the list no longer has enough money, or the payout was cancelled before |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents. It can be used 100 times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or the number of uses is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, no such coupon, or no such payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes are at most 100 bytes long. Upper and lower case are the same: `spring` is `SPRING`.

Payout names are at most 100 bytes long. Upper and lower case are the same: `p-77` is `P-77`. A name is used up only when the payout is done. After a refusal the same name can be sent again, with a new key.

The same person can be in the list of a payout more than once. Everybody in the list gets one entry per line, the payer gets one entry with the total.

A payout can be cancelled one time. After a refusal because somebody did not have enough money, it can be tried again later, with a new key. The name of a cancelled payout stays used. Cancelling writes the same entries the other way round: one per line for everybody in the list, one with the total for the payer. A payer who is also in the list needs enough money for their own lines too. Payouts from before cancelling existed can be cancelled as well. If the book does not show clearly who got the money of such an old payout, the answer is `409`.

When an invited friend puts money in for the first time with `/deposit`, the friend and the customer who invited them each get a bonus of 500 cents. This happens once per friend, later deposits are just deposits. Balances from `/reset`, coupons, transfers, payouts and the bonus itself do not count as putting money in. The bonus is a separate entry in both accounts.
