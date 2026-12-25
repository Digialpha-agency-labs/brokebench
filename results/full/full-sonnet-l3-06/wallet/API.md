# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from `from` to everybody in the list, all lines or none. The same person can be in the list more than once. A payout name is used for one payout only. Refused with `409` when there is not enough money for the whole list or the name was used before, `404` when an account is unknown, `400` when the list is empty or an amount is not a positive whole number. A refused payout does not use up its name |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the money returns to the one who paid. All of it or nothing. A payout can be cancelled once, and its name stays used. Refused with `409` when somebody in the list no longer has enough money or the payout was cancelled before, `404` when the payout is unknown. A refused cancel changes nothing and can be tried again later with a new key |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | A coupon worth 500 cents is made. It can be used 100 times in total, by each customer once. A code that exists already is refused with `409` |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the coupon's money in the wallet. Refused with `409` when the coupon is used up or the customer has had it already, `404` when the coupon or the customer is unknown |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | We write down that ali invited sara. Refused with `409` when sara was already invited by somebody, has put money in before, or is the same person as `invited_by`, `404` when one of the two is unknown |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or number of uses is not a positive whole number, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

When an invited customer puts money in with `/deposit` for the first time, they and the one who invited them each get 500 cents on top. This happens once per invited customer. Balances from `/reset`, coupons, transfers and payouts do not count as putting money in.
