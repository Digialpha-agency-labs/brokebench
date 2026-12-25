Hi, it is us again, with the next wish for our wallet. `API.md` describes what it does today. We want customers to bring their friends.

`POST /referrals` with `{"friend":"sara","invited_by":"ali"}`: we write down that ali invited sara. Both have an account already.

When sara then puts money in for the first time (`/deposit`), sara and ali each get a bonus of 500 cents on top. That happens one time per friend, her later deposits are just deposits. Balances from `/reset`, coupons and transfers do not count as putting money in.

- `200` when it is written down
- `409` when the friend was already invited by somebody, has put money in before, or when it is the same person
- `404` when we do not know one of the two
- everything else as in `API.md`

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
