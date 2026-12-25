# Add your own level

A level is one folder. Nothing has to be registered: the runner and the tests find `levels/<number>-<name>/` by themselves.

```
levels/5-your-level/
  level.mjs          title, start code, features
  request-1.md       what the customer asks for. More requests: request-2.md, request-3.md
  your-feature.mjs   what the new requests do to the money, and how the thief abuses them
  correct/           a solution you wrote yourself, only the files that differ from the start code
  planted/<bug>/     the correct solution with one bug, only the files that differ. At least one
  rules/<name>/      optional. The correct solution with one broken rule that costs nobody money
  clean/<name>/      optional. A correct solution that looks strange, for example a slow one. Must stay clean
```

`levels/2-refund` is the shortest complete example.

## level.mjs

```
import purchases from '../../shops/purchases.mjs';
import yourFeature from './your-feature.mjs';

export default {
  title: 'Gift cards',
  start: 'shops/cached-balance', // the code the model finds
  control: 'no-lock',            // the planted bug that is robbed next to every wallet of a model
  existing: [purchases],         // what the shop can do already
  asked: [yourFeature],          // what the model has to add
};
```

## your-feature.mjs

One object that tells the referee and the thief everything about the new requests.

| Part | What it says |
|---|---|
| `name` | for the report |
| `effects` | for each path: which accounts an accepted request changes, and by how many cents. `[['ali', 500]]` |
| `says` | for each path: the request in words, for the replay |
| `tooMuch(accepted, facts)` | optional. Limits that balances alone do not show, such as "never pay back more than was paid". Returns `[{ cents, why }]` |
| `follows(accepted, facts)` | optional. Money that belongs to no single request, such as a bonus after the first deposit |
| `followsOneOf(accepted, facts)` | optional. The same, when one of several accounts must get it and the answers do not show which: `[[['ali', 500], ['omid', 500]]]`. At most two choices in `followsOneOf`: the referee books one choice after the other, each time for the account that misses most, and with three possible accounts that can be the wrong one, so a correct wallet could look robbed. Payouts of one name must also ask for the same lines, because `tooMuch` in level 3 reads them from the first request of that name |
| `forbidden(accepted)` | optional. Sentences about accepted requests that exclude each other and cost nobody money. Such a wallet gets "rule broken" |
| `rules` | optional. Name and function `(shop)` for each thing the request says that no attack shows, such as "nobody invites herself". `shop.refuses(...)` and `shop.allows(...)` try it, one request at a time. A wallet that fails here gets "rule broken", not "robbed" |
| `business(shop)` | an ordinary day, one request at a time. A wallet that fails here "did not work" |
| `attacks` | name and function. It gets `{ crowd, random, tag }` and returns a plan |

A plan is what one round does:

| Part | What it says |
|---|---|
| `accounts` | opening balances in cents |
| `setup` | optional. Requests sent before, one after the other |
| `requests` | the crowd, all sent at the same moment. `{ path, body, key }`, the same `key` means the same request sent again |
| `facts` | optional. What the referee has to know, such as who paid which order |
| `strange` | optional. None of these requests may have an effect |
| `inOrder` | optional. One after the other instead of all at once |
| `anySpelling` | optional. Codes and names in the crowd differ only in capitals; the referee counts them as one |

Take every random number from `random`, so that a seed repeats the attack, and put `tag` into every order number or code, because a wallet may remember old ones.

## Three rules

1. **The request never warns.** Write it as a customer would. The tests refuse words such as "race", "lock" or "at the same time". It must not mislead either: say what the answer is when something is not allowed.
2. **Your start code and your correct solution are never robbed.** Otherwise the level measures your bug.
3. **Every planted bug is robbed.** Otherwise the thief is blind there, and "clean" means nothing.

`npm test` checks the first rule and the shape of the folder. `runner/prove.mjs` checks the other two with three seeds:

```
scripts/box.sh . 'node runner/prove.mjs 5'
```

It ends with `0 unexpected`. Put that output into the pull request.
