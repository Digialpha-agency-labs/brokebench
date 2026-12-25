# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first time an invited friend does this, the friend and the inviter each get a bonus, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents. It can be used 100 times in total, once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money of the coupon. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as the inviter |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from ali to everybody in the list, or to nobody. Refused with `409` when ali does not have enough for the whole list or the payout name was used before, see below |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | We take a payout back. Everybody in the list gives back what they got and the payer gets the total, or nothing moves. Refused with `409` when somebody in the list no longer has enough or the payout was cancelled before, see below |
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

Coupon codes do not distinguish upper and lower case: `spring` and `SPRING` are the same coupon.

When an invited friend puts money in with `/deposit` for the first time, the friend and the inviter each get 500 cents on top, together with the deposit. This happens once per friend. Balances from `/reset`, coupons, transfers, payouts and bonuses do not count as putting money in. The bonuses are separate entries in `GET /accounts/...`.

The same person can be in the list of a payout more than once and then gets every line. In `GET /accounts/...` the payer sees one entry with the total, and the others see one entry for each of their lines. A payout name is used up only when the payout is done: after a refusal, for example because of too little money, the same name can be sent again with a new key. Payout names do not distinguish upper and lower case.

A payout can be cancelled once. After a refusal because of too little money it can be tried again later with a new key. The name of a cancelled payout stays used up. In `GET /accounts/...` everybody in the list sees one entry for each line they give back, and the payer sees one entry with the total. Everybody gives back first and then the payer gets the total, so a payer who is also in the list needs enough money for their own lines too. Payouts from before this request existed can be cancelled as well. In the rare case that the old entries do not show for sure who got the money, this is refused with `409`. Money that comes back does not count as putting money in.
