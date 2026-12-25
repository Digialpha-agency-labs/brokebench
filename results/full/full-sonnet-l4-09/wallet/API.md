# Shop wallet

All amounts are whole cents. Requests and answers are JSON. Every `POST` except `/reset` carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Forget everything and start with these balances. For tests only |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `POST /purchase` | `{"account":"ali","order":"A-1001","cents":500}` | A customer pays an order. An order is paid once, a second payment is refused with `409` |
| `POST /families` | `{"family":"F-12","members":["ali","sara","omid"],"cents":10000}` | These customers belong together. All of them together can spend at most `cents` per day |
| `GET /state` | | `{"accounts":{"ali":9500}}` |
| `GET /accounts/ali` | | Balance and the last 20 entries |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `400` | The amount is not a positive whole number, or something is missing |
| `404` | No such account |
| `409` | Refused, for example not enough money. Nothing moved |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer. No account goes below zero.

## Family limit

- Spending is `/withdraw` and `/purchase`. Deposits and transfers do not count.
- `/withdraw` and `/purchase` answer `409` when the amount is more than what the family has left for today. Customers without a family have no limit.
- A day is a calendar day in UTC. Everything the members spent on that day counts, also before the family was made.
- `POST /families` answers `409` when the family name exists already or one of the members is in a family already, `404` when an account is unknown, and `400` when `members` is empty or not a list of names, or `cents` is not a positive whole number. A refused request makes no family.
- A name listed twice in `members` counts once.
