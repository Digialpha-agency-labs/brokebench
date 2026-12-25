# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in. The first deposit of an invited friend also pays the referral bonus, see below |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from ali to everybody in the list, or to nobody. Refused with `409` when ali does not have enough for the whole list or the payout name was used before, see below |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Take a payout back: everybody in the list gives back what they got and the payer gets it all, or nothing moves. Refused with `409` when somebody in the list no longer has enough or the payout was cancelled before, see below |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | Make a coupon worth 500 cents. It can be used 100 times in total, and once by each customer. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the worth of the coupon in the wallet. Refused with `409` when the coupon is used up or this customer has had it already |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or is the same person as the inviter |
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

Coupon codes are at most 100 bytes long. Upper and lower case make no difference: `spring` is the same coupon as `SPRING`.

A payout name is at most 100 bytes long and is used for one payout only. Upper and lower case make no difference: `p-77` is the same name as `P-77`. A refused payout does not use up its name: it can be sent again with the same name and a new key. The same person can be in the list more than once. The payer gets one entry with the total, `payout P-77`. Everybody else gets one entry per line of the list, `payout P-77 from ali`. Money from a payout does not count as putting money in for the referral bonus.

A payout is cancelled as a whole and only once. This also works for payouts from before cancelling existed. A refused cancellation changes nothing: it can be sent again later with a new key, for example when the money is there again. Somebody who is in the list more than once gives back the sum of their lines. A payer who is in their own list needs the money for their own lines too. The payer gets one entry with the total, `cancelled payout P-77`. Everybody else gets one entry per line of the list, `cancelled payout P-77 from ali`. The name of a cancelled payout stays used: a corrected payout needs a new name. Money that comes back does not count as putting money in for the referral bonus.

When an invited friend puts money in for the first time with `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend, later deposits are just deposits. Balances from `/reset`, coupons, transfers and the bonus itself do not count as putting money in. The bonus is an entry of its own: `invited by ali` for sara, `invited sara` for ali.
