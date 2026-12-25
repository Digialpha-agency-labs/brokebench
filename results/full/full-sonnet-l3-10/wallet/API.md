# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, or to nobody. The same person can be in the list more than once. A payout name is used for one payout only. Refused with `409` when there is not enough money for the whole list or the name was used before |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | A payout is taken back: everybody in the list returns what they got to the one who paid, or nothing moves. A payout can be cancelled once. Refused with `409` when somebody in the list no longer has enough money or it was cancelled before |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth `cents`. It can be used `uses` times in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the coupon's money in the wallet, once per coupon. Refused with `409` when the coupon is used up or the customer has had it |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Both have an account already. Refused with `409` when the friend was already invited by somebody, has put money in before, or when it is the same person |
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

When an invited customer puts money in with `/deposit` for the first time, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons and transfers do not count as putting money in.

A payout with an empty list, or with an amount that is not a positive whole number, gets `400`, and an unknown account in it gets `404`. A refused payout does not use up its name. Payout names ignore upper and lower case. The sender's book gets one line with the total, and each line of the list appears in the receiver's book. A payout does not count as putting money in.

A cancelled payout stays in the books: each line of the list appears again in the receiver's book as money going out, and the sender's book gets one line with the total coming back. A refused cancel can be tried again later (with a new key). The name of a cancelled payout stays used. Cancelling does not count as putting money in. If the sender is also in the list, they need to hold what they got at the time of the cancel, like everybody else.

`uses` must be a positive whole number, otherwise `400`. Coupon codes ignore upper and lower case: `spring` and `SPRING` are the same coupon.
