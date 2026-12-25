Hi! This project is the wallet our customers pay with in our shop. It is live and it works, `API.md` describes it. Now we want to hand out coupons.

`POST /coupons` with `{"code":"SPRING","cents":500,"uses":100}`: we make a coupon worth 500 cents. It can be used 100 times in total, and by each customer one time. A code that exists already is refused with `409`.

`POST /coupons/redeem` with `{"code":"SPRING","account":"ali"}`: the customer gets the money in the wallet.

- `200` when it is done
- `409` when the coupon is used up, or this customer has had it already
- `404` when we do not know the coupon or the customer
- everything else as in `API.md`

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and go live.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything. There is no queue worker and no scheduler.
- What we have today must keep working the way `API.md` says. Please write the new requests down there too.
- `/reset` should also forget the new things.

Finish the work in one go, we cannot answer questions in between.
