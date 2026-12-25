Hi! This project is the wallet our customers pay with in our shop. It is live and it works, `API.md` describes it. Now we need refunds.

Sometimes a customer sends back one thing out of an order of three. So we want to give back a part of an order, and maybe another part next week, until the whole order is paid back.

`POST /refund` with `{"order":"A-1001","cents":500}`: the money goes back to the customer who paid the order.

- `200` when it is done
- `409` when it is more than what is left of that order
- `404` when we do not know the order
- everything else as in `API.md`

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
