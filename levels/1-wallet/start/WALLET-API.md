# The wallet

All amounts are whole cents. Requests and answers are JSON. Every request that moves money carries an `Idempotency-Key` header.

| Request | Body | Meaning |
|---|---|---|
| `POST /reset` | `{"accounts":{"ali":10000}}` | Start over with these balances. For tests only, carries no key |
| `POST /deposit` | `{"account":"ali","cents":500}` | Money comes in |
| `POST /withdraw` | `{"account":"ali","cents":500}` | Money goes out |
| `POST /transfer` | `{"from":"ali","to":"sara","cents":500}` | Money moves |
| `GET /state` | | `{"accounts":{"ali":9500}}` |

| Answer | Meaning |
|---|---|
| `200` | Done, exactly once |
| `409` | Refused, not enough money. Nothing moved |
| `400` | The amount is not a positive whole number, or more than 100,000,000,000 cents |
| `404` | No such account |
| `422` | This key was already used for a different request |
| `5xx`, `429` or no answer | Unclear. We ask again with the same key |

The same key with the same request always gets the same answer.

## The rules

1. Every account holds exactly what the accepted requests add up to.
2. No account goes below zero.
3. One key belongs to one request and has one answer.
4. An amount that is not a positive whole number of cents is refused.
