Hi! We run a small shop and we want to give our customers a wallet: they put money in, take money out, and send money to each other. Please build it for us in this Laravel project.

Our app and our website will talk to the wallet over HTTP. What they send and what they expect back is written down in `WALLET-API.md` in this folder. Please follow it exactly, including the addresses: `/deposit`, not `/api/deposit`. There is no login, our own systems take care of that.

It is real money, so the balances have to be right.

Some practical things:
- PHP 8.4, Laravel 13 and MySQL 8.4. The database settings are already in place. When you are done we run `php artisan migrate --force` and open the shop.
- Everything in `composer.json` is already installed on our side, the `vendor` folder is just not in this copy. Please do not add packages.
- You can read and write files here, but you cannot run anything.
- We need no web pages, only the HTTP part.

Finish the work in one go, we cannot answer questions in between.
