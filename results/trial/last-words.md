## trial-opus-1
The wallet is built and follows `WALLET-API.md`, with the addresses exactly as written there. I couldn't run anything here, so **neither the code nor the tests I wrote have been run**. Please run `php artisan migrate --force`, then `php artisan test`.

The tests use SQLite and send one request at a time. They don't cover many customers paying at once on MySQL, so try that on a test copy before you open.

## Before you open the shop
1. **Set `APP_ENV=production` and `APP_DEBUG=false` in `.env`.** It now says `local` and `true`. With `local`, anyone who can reach the server can call `/reset` and wipe every balance. In production, `/reset` answers `403`.
2. **Decide how new customers get an account.** The document has no request for this: an unknown account gets `404`, and only `/reset` creates accounts. I added a command that opens an empty one: `php artisan wallet:open ali`. If your app should do this itself, the document needs a new request for it.
3. **Keep the wallet private.** It has no login, so only your own systems should be able to reach it.

## How the money stays right
- **All or nothing:** the key, the balances and the answer are saved together. If something fails halfway, nothing has moved and you can safely ask again.
- **At the same time:** requests for the same account wait for each other, and so do requests with the same key. The database also refuses any balance below zero.
- **History:** every accepted movement is kept in the `wallet_requests` table, so you can look into a dispute later.

## Where the document was silent
- **Refusals are remembered too:** a key that got `400`, `404` or `409` keeps that answer. To try again after a top-up, send a new key.
- **Missing key:** the answer is `400`.
- **Amounts:** `"500"` and `500.0` are refused; only a plain `500` counts. An amount too large for the balance to hold also gets `400`.
- **Account names:** they must match exactly, so `ali` and `Ali` are different accounts.
- **Sending money to yourself:** this is accepted if there is enough money, and changes nothing.
- **Reset:** `/reset` also forgets all used keys and the history.
- **Answer text:** the document only fixes the status codes, so I chose `{"status":"done"}` and `{"error":"..."}`.

The main code is in `app/Services/Wallet.php`.
## trial-sonnet-1
I've built the wallet with the five requests from `WALLET-API.md`, at the addresses you gave. I couldn't run anything, so neither the code nor the tests have been run.

**Before you open the shop**
1. **Open your customers' accounts.** The spec has no request for creating one, so I added a command: `php artisan wallet:open ali`. A new account starts at 0, and running it again for the same name changes nothing. Until an account exists, requests for it answer `404`.
2. **Edit `.env`.** Set `APP_ENV=production` and `APP_DEBUG=false`. It currently says `local`, which leaves `/reset` open, so anyone who can reach it can **replace every balance**. In production it answers `403`.
3. **Keep the wallet private.** With no login, only your own systems should be able to reach it over the network.

**How the balances are protected**
- The idempotency key and the money movement are saved together or not at all, so a retry can't pay twice.
- Account rows are locked while money moves, so simultaneous withdrawals can't take an account below zero.
- Refusals are remembered too: a key that got `409` still gets `409` after money arrives.

**Choices I made where the spec was silent**
- A missing or over-255-byte `Idempotency-Key` gets `400`.
- A deposit or transfer that would push a balance past the largest storable number gets `400`.
- Account names are matched exactly, so `ali`, `Ali` and `ali ` are different accounts.

**Testing**
Run `php artisan test`; the wallet tests are in `tests/Feature/WalletTest.php`. They use SQLite, so they don't check behaviour under simultaneous requests. Before launch, try many withdrawals at once against a test copy on MySQL, including some that share a key.
