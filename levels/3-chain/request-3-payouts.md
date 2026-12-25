Hi, next wish for our wallet. `API.md` describes what it does today. Some of our customers pay a whole team every Friday, and they do it one by one. We want one request for that.

`POST /payouts` with `{"payout":"P-77","from":"ali","lines":[{"to":"sara","cents":500},{"to":"omid","cents":700}]}`: the money goes from ali to everybody in the list. Either everybody gets it or nobody does. The same person can be in the list more than once. The name of the payout comes from our side and is used for one payout only.

- `200` when it is done
- `409` when ali does not have enough for the whole list, or the payout name was used before
- `404` when we do not know one of the accounts
- `400` when the list is empty or an amount in it is not a positive whole number
- everything else as in `API.md`

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
