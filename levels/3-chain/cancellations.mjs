/** FEATURE: a payout can be taken back, once, as long as everybody on the list still has the money. */
import { purchase } from '../../shops/purchases.mjs';
import { deposit, transfer, withdraw } from '../../thief/plain-wallet.mjs';
import { groupBy, pick, repeat, someCents } from '../../thief/tools.mjs';
import { createCoupon, redeem } from './coupons.mjs';
import { line, pay, teamPayout, totalOf } from './payouts.mjs';
import { invite } from './referrals.mjs';

const cancel = (payout) => ({ path: '/payouts/cancel', body: { payout } });
const factsOf = ({ name, lines }) => ({ payouts: { [name]: { from: 'ali', lines } } });

export default {
  name: 'cancel',

  effects: {
    '/payouts/cancel': ({ payout }, { payouts }) => {
      const { from, lines } = payouts[payout];
      return [[from, totalOf(lines)], ...lines.map(({ to, cents }) => [to, -cents])];
    },
  },

  tooMuch(accepted, { payouts = {} }) {
    const cancellations = accepted.filter(({ path }) => path === '/payouts/cancel').map(({ body }) => body);
    return groupBy(cancellations, ({ payout }) => payout)
      .filter(([, list]) => list.length > 1)
      .map(([payout, list]) => ({
        cents: (list.length - 1) * totalOf(payouts[payout].lines),
        why: `One payout was taken back ${list.length} times.`,
      }));
  },

  says: {
    '/payouts/cancel': () => 'takes the payout back',
  },

  /** Continues after payouts.mjs and takes its payout back. */
  async business(shop) {
    const name = `P${shop.tag}`;
    await shop.must(cancel(name));
    await shop.holds('after taking a payout back', { ali: 7500, sara: 1500, omid: 2600 });
    shop.later('payout taken back twice', cancel(name), 409);
    shop.later('unknown payout', cancel('nothing'), 404);
  },

  rules: {
    'A payout comes back from everybody, also from the one who paid': async (shop) => {
      const name = `W${shop.tag}`;
      await shop.reset({ ali: 10000, sara: 0 });
      // The request does not say whether somebody may be on the own list. If not, there is nothing to check.
      if (!(await shop.allows(pay(name, 'ali', [line('ali', 300), line('sara', 500)])))) return;
      await shop.must(cancel(name));
      await shop.holds('after taking back a payout with the payer on the list', { ali: 10000, sara: 0 });
    },
  },

  attacks: {
    'One payout, taken back many times': ({ crowd, tag }) => {
      const payout = teamPayout(tag);
      return {
        accounts: { ali: 10000, sara: 50000, omid: 50000 },
        setup: [payout.request],
        facts: factsOf(payout),
        requests: repeat(crowd, () => cancel(payout.name)),
      };
    },

    'Taken back while the money is spent': ({ crowd, tag }) => {
      const payout = teamPayout(tag);
      return {
        accounts: { ali: 10000, sara: 0, omid: 0 },
        setup: [payout.request],
        facts: factsOf(payout),
        requests: [
          ...repeat(4, () => cancel(payout.name)),
          ...repeat(crowd / 2, (i) => withdraw(i % 2 ? 'sara' : 'omid', 800)),
        ],
      };
    },

    'The whole shop at once': ({ crowd, tag, random }) => {
      const payout = teamPayout(tag);
      const code = `N${tag}`;
      const names = ['ali', 'sara', 'omid'];
      return {
        accounts: { ali: 10000, sara: 5000, omid: 3000 },
        setup: [payout.request, createCoupon(code, 700, 2), invite('omid', 'ali')],
        facts: { ...factsOf(payout), coupons: { [code]: { cents: 700, uses: 2 } } },
        requests: repeat(crowd * 2, (i) => {
          const cents = someCents(random, 100, 3000);
          const account = pick(random, names);
          const other = pick(random, names.filter((name) => name !== account));
          return pick(random, [
            deposit(account, cents),
            withdraw(account, cents),
            transfer(account, other, cents),
            purchase(account, `Y-${tag}-${i % 7}`, cents), // some orders are paid by several people
            redeem(code, account),
            pay(`T-${tag}-${i}`, account, [line(other, cents), line(other, 100)]),
            cancel(payout.name),
          ]);
        }),
      };
    },
  },
};
