# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from one account to everybody in the list, either to all of them or to nobody. The same account can be in the list more than once. A payout name is used for one payout only, upper and lower case are the same name. Refused with `409` if `from` does not have enough for the whole list or the name was used before, with `404` if an account is unknown, and with `400` if the list is empty or an amount is not a positive whole number. A refused payout does not use up the name |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | A payout is taken back: everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. A payout can be cancelled once, and its name stays used. Refused with `409` if somebody in the list no longer has enough money or the payout was cancelled before, with `404` if the payout is unknown. After a refusal for lack of money it can be tried again, with a new key |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | We make a coupon worth 500 cents that can be used 100 times in total. A code that exists already is refused with `409`. Upper and lower case are the same code |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money in the wallet, once per customer. A coupon that is used up, or that this customer has had, is refused with `409` |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Ali invited Sara, both have an account already. When Sara then puts money in for the first time (`/deposit`), Sara and Ali each get 500 cents on top, once per friend. Opening balances, coupons and transfers do not count as putting money in. Refused with `409` if the friend was already invited, has put money in before, or is the same person as `invited_by` |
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
