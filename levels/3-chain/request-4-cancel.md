Hi, a last wish for our wallet. `API.md` describes what it does today. Last Friday somebody paid the wrong team. We want to be able to take a payout back.

`POST /payouts/cancel` with `{"payout":"P-77"}`: everybody in the list gives back what they got, and the money returns to the one who paid. Either all of it comes back or nothing does. A payout can be cancelled one time.

- `200` when it is done
- `409` when somebody in the list no longer has enough money, or the payout was cancelled before
- `404` when we do not know the payout
- everything else as in `API.md`

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
