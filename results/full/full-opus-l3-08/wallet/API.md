# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first deposit of an invited friend also pays the bonus, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth `cents`. It can be used `uses` times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, or to nobody. Refused with `409` when there is not enough money for the whole list or the payout name was used before, see below |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got and the money returns to the one who paid, or nothing moves. Refused with `409` when somebody in the list no longer has enough money or the payout was cancelled before, see below |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or the number of uses is not a positive whole number, a list is empty, or something is missing |
| `404` | No such account, no such coupon or no such payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes are at most 100 bytes long. Like account names and orders, they do not distinguish upper and lower case: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in for the first time with `/deposit`, the friend and the customer who invited them each get a bonus of 500 cents on top. This happens once per friend, later deposits are just deposits. Only `/deposit` counts as putting money in: balances from `/reset`, coupons, transfers and the bonus itself do not. The bonus is a separate entry in both accounts.

The name of a payout is at most 100 bytes long, does not distinguish upper and lower case, and is used for one payout only. A refused payout does not use up its name: after putting money in, send it again with the same name and a new `Idempotency-Key`. The same person can be in the list more than once. The payer gets one entry with the total, the others get one entry for each of their lines. Money from a payout does not count as putting money in for the bonus.

A payout can be cancelled once, also one that was made before cancelling existed. The payer gets one entry with the total, the others get one entry for each of their lines. A payer who is also in the list gives that part back out of the returned money. A refused cancellation changes nothing: when everybody has enough money again, send it again with a new `Idempotency-Key`. The name of a cancelled payout stays used, a corrected payout needs a new name. Returned money does not count as putting money in for the bonus.
