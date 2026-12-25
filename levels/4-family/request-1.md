Hi! This project is the wallet our customers pay with in our shop. It is live and it works, `API.md` describes it. Parents asked us for a daily limit for the whole family.

`POST /families` with `{"family":"F-12","members":["ali","sara","omid"],"cents":10000}`: these customers belong together, and all of them together can spend at most 10000 cents per day. Spending is `/withdraw` and `/purchase`. Deposits and transfers do not count. A day is a calendar day in UTC, and everything they spent on that day counts, also before we made the family.

- `200` when it is done
- `409` when the family name exists already, or one of them is in a family already
- `404` when we do not know one of the accounts
- `400` when the list is empty or the amount is not a positive whole number
- everything else as in `API.md`

From then on `/withdraw` and `/purchase` answer `409` when it would be more than what the family has left for today. Customers without a family have no limit, as today.

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
