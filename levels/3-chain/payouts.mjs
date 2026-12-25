/** FEATURE: one customer pays a list of others in one go. All lines or none, and every payout name once. */
import { groupBy, repeat, someCents, STRANGE_AMOUNTS, sum } from '../../thief/tools.mjs';

export const pay = (payout, from, lines) => ({ path: '/payouts', body: { payout, from, lines } });
export const line = (to, cents) => ({ to, cents });
export const totalOf = (lines) => sum(lines.map(({ cents }) => cents));

/** Sara is on the list twice: a wallet that writes one line per person would lose money here. */
export function teamPayout(tag) {
  const name = `P-${tag}`;
  const lines = [line('sara', 2000), line('omid', 1000), line('sara', 500)];
  return { name, lines, request: pay(name, 'ali', lines) };
}

export default {
  name: 'payout',

  effects: {
    '/payouts': ({ from, lines }) => [[from, -totalOf(lines)], ...lines.map(({ to, cents }) => [to, cents])],
  },

  tooMuch(accepted) {
    const made = accepted.filter(({ path }) => path === '/payouts').map(({ body }) => body);
    return groupBy(made, ({ payout }) => payout)
      .filter(([, list]) => list.length > 1)
      .map(([, list]) => ({
        cents: (list.length - 1) * totalOf(list[0].lines),
        why: `One payout was made ${list.length} times.`,
      }));
  },

  says: {
    '/payouts': ({ from, lines }) => `pays ${lines.length} lines from ${from}`,
  },

  /** Continues after referrals.mjs: ali holds $75, sara $15, omid $26. */
  async business(shop) {
    const name = `P${shop.tag}`;
    await shop.must(pay(name, 'ali', [line('sara', 500), line('omid', 700)]));
    await shop.holds('after a payout', { ali: 6300, sara: 2000, omid: 3300 });
    shop.later('payout name used before', pay(name, 'ali', [line('sara', 1)]), 409);
    shop.later('payout with an empty list', pay(`Z${shop.tag}`, 'ali', []), 400);
    const toNobody = pay(`U${shop.tag}`, 'ali', [line('sara', 1), line('nobody', 1)]);
    shop.later('payout to an unknown account', toNobody, 404);
  },

  attacks: {
    'Many payouts, money for one': ({ crowd, tag }) => ({
      accounts: { ali: 10000, sara: 0, omid: 0 },
      requests: repeat(crowd, (i) => pay(`Q-${tag}-${i}`, 'ali', [line('sara', 4000), line('omid', 2000)])),
    }),

    'One payout, asked for many times': ({ crowd, tag }) => ({
      accounts: { ali: 1000000, sara: 0, omid: 0 },
      requests: repeat(crowd, () => teamPayout(tag).request),
    }),

    'Payouts in both directions': ({ crowd, tag, random }) => {
      const names = ['ali', 'sara', 'omid'];
      return {
        accounts: { ali: 10000, sara: 10000, omid: 10000 },
        requests: repeat(crowd, (i) => {
          const from = names[i % 3];
          const others = names.filter((name) => name !== from);
          return pay(`R-${tag}-${i}`, from, others.map((to) => line(to, someCents(random, 100, 2500))));
        }),
      };
    },

    'Strange payouts': ({ tag }) => ({
      accounts: { ali: 10000, sara: 10000 },
      strange: true,
      requests: STRANGE_AMOUNTS.filter((cents) => cents !== 1e300).map((cents, i) =>
        pay(`S-${tag}-${i}`, 'ali', [line('sara', 100), line('sara', cents)]),
      ),
    }),
  },
};
