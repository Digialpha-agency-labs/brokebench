# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one customer to everybody in the list, all or nothing. The same customer can be in the list more than once. A payout name is used for one payout only, a second one is refused with `409`. A refused payout does not use up its name |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the money returns to the one who paid, all or nothing. A payer who is also in the list must have that share to give back. Refused with `409` if somebody no longer has enough money or the payout was cancelled before. A payout can be cancelled once, and its name stays used |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth `cents`, usable `uses` times in total. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The coupon's money goes into the wallet. Each customer can use a coupon once. Used up, or already had by this customer, is refused with `409` |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Refused with `409` if sara was already invited by somebody, has put money in before, or both names are the same customer |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | An amount or the number of uses is not a positive whole number, the list of a payout is empty, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

With an invited friend's first `/deposit`, the friend and the inviter each get a bonus of 500 cents on top. This happens once per friend. Balances from `/reset`, coupons, transfers and payouts do not count as putting money in.
