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
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as the inviter |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | ali pays everybody in the list, or nobody. Refused with `409` when ali does not have enough for the whole list or the payout name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got and the payer gets the total back, or nothing moves. Refused with `409` when somebody in the list no longer has enough or the payout was cancelled before |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount (or `uses` of a coupon) is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, no such coupon, or no such payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes do not distinguish upper and lower case: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in for the first time with `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend; later deposits are just deposits. The bonus is a separate entry in both accounts. Balances from `/reset`, coupons, transfers and bonuses do not count as putting money in. Payouts do not count either.

The same person can be in the list of a payout more than once and then gets every amount. The payer has one entry with the total, the others have one entry for each line. A payout name is used up only when the payout is done: after a refused payout (for example not enough money) the same name can be sent again, with a new key. Payout names do distinguish upper and lower case: `p-77` and `P-77` are two payouts.

A payout can be cancelled once. After a refused cancellation (for example somebody does not have enough money) it can be tried again, with a new key. Somebody who is in the list more than once gives every amount back. A payer who is in the list must have that amount too before the total comes back. In the book everybody has one entry for each line given back, and the payer has one entry with the total. The name of a cancelled payout stays used. Money that comes back does not count as putting money in.
