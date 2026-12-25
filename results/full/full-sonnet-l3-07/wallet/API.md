# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, either to all or to none. A person can be in the list more than once. A payout name is used for one payout only. Refused with `409` if `from` does not have enough for the whole list or the name was used before. `404` if one of the accounts is unknown |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Take a payout back: everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. A payout can be cancelled one time. Refused with `409` if somebody in the list no longer has enough money or the payout was cancelled before. `404` if the payout is unknown |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | Make a coupon worth 500 cents that can be used 100 times in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the coupon's money in the wallet, once per customer. Refused with `409` if the coupon is used up or this customer has had it. `404` if the coupon or the customer is unknown |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Write down that ali invited sara. Refused with `409` if sara was already invited by somebody, has put money in before, or is the same person as ali. `404` if one of the two is unknown |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount (or `uses`) is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

Coupon codes are not case sensitive: `SPRING` and `spring` are the same coupon.

Payout names are not case sensitive either: `P-77` and `p-77` are the same name. A refused payout does not use up its name, so it can be sent again with a new key, for example after a deposit.

In the entries of an account, a payout is one line with the total for the payer and one line per list entry for those who are paid. Money from a payout does not count as putting money in.

A cancelled payout shows in the entries the same way, in reverse: one line per list entry for those who give back and one line with the total for the payer. Money that comes back does not count as putting money in. The name of a cancelled payout stays used. A refused cancellation changes nothing, so it can be sent again with a new key, for example after a deposit.

When an invited friend puts money in for the first time (`/deposit`), the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons, transfers and bonuses do not count as putting money in.
