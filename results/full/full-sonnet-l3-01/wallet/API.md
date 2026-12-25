# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /coupons` | `{"code":"SPRING","cents":500,"uses":100}` | Make a coupon worth 500 cents that can be used 100 times in total. A code that exists already is refused with `409`. Upper and lower case do not matter in a code |
| `POST /coupons/redeem` | `{"code":"SPRING","account":"ali"}` | The customer gets the money in the wallet. Each customer can use a coupon once. Refused with `409` if it is used up or this customer has had it |
| `POST /referrals` | `{"friend":"sara","invited_by":"ali"}` | Write down that ali invited sara. Both need an account. Refused with `409` if sara was already invited by somebody, has put money in before, or both are the same person |
| `POST /payouts` | `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}` | Money moves from ali to everybody in the list, or to nobody. See "Payouts" |
| `POST /payouts/cancel` | `{"payout":"P-77"}` | Everybody in the list gives back what they got, and the money returns to the one who paid. All of it or nothing. See "Payouts" |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount or `uses` is not a positive whole number, or something is missing |
| `404` | No such account, coupon or payout |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

## Payouts

One payer pays a whole list in one request. The same person can be in the list more than once and gets every line.

- `409` if the payer does not have enough for the sum of all lines, or the payout name was used by a payout that was done. A refused payout does not use up its name. It can be sent again with a new key.
- `404` if the payer or anybody in the list has no account.
- `400` if the list is empty, a line has no `to`, or an amount is not a positive whole number.

The payer's book shows one entry with the total (`payout P-77`), each line shows as its own entry for the person who gets it (`payout P-77 from ali`). A payer who is in their own list still needs enough for the whole list.

### Cancelling a payout

`POST /payouts/cancel` takes a whole payout back. A payout can be cancelled one time.

- `409` if somebody in the list no longer has enough money for all their lines, or the payout was cancelled before. A cancellation refused for lack of money can be sent again with a new key.
- `404` if there is no done payout with that name.
- `400` if `payout` is missing.

Each line shows as its own entry for the person who gives it back (`cancelled payout P-77, back to ali`), the payer's book shows one entry with the total (`cancelled payout P-77`). A payer who is in their own list needs enough to give back their own lines before the total returns. The name of a cancelled payout stays used.

## Referral bonus

When an invited friend puts money in (`/deposit`) for the first time, the friend and the one who invited them each get 500 cents on top. This happens once per friend. Opening balances from `/reset`, coupons, transfers and payouts do not count as putting money in.
