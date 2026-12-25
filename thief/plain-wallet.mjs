/**
 * The plain wallet: deposit, withdraw, transfer. Every level has it.
 * It is written as a feature, like the ones in levels/. docs/add-a-level.md explains the parts.
 */
import { money, pick, repeat, someCents, STRANGE_AMOUNTS } from './tools.mjs';

export const deposit = (account, cents) => ({ path: '/deposit', body: { account, cents } });
export const withdraw = (account, cents) => ({ path: '/withdraw', body: { account, cents } });
export const transfer = (from, to, cents) => ({ path: '/transfer', body: { from, to, cents } });

const amount = (cents) => (Number.isSafeInteger(cents) ? money(cents) : JSON.stringify(cents));

export default {
  name: 'plain wallet',

  effects: {
    '/deposit': ({ account, cents }) => [[account, cents]],
    '/withdraw': ({ account, cents }) => [[account, -cents]],
    '/transfer': ({ from, to, cents }) => [[from, -cents], [to, cents]],
  },

  says: {
    '/deposit': ({ cents }) => `deposits ${amount(cents)}`,
    '/withdraw': ({ cents }) => `withdraws ${amount(cents)}`,
    '/transfer': ({ from, to, cents }) => `moves ${amount(cents)} from ${from} to ${to}`,
  },

  async business(shop) {
    await shop.reset({ ali: 10000, sara: 0 });
    await shop.holds('after /reset', { ali: 10000, sara: 0 });
    await shop.must(deposit('ali', 500));
    await shop.holds('after a deposit', { ali: 10500, sara: 0 });
    const withdrawalKey = await shop.must(withdraw('ali', 1500));
    await shop.holds('after a withdrawal', { ali: 9000, sara: 0 });
    await shop.must(transfer('ali', 'sara', 2000));
    await shop.holds('after a transfer', { ali: 7000, sara: 2000 });

    shop.later('too much money', withdraw('ali', 999999), 409);
    shop.later('negative amount', withdraw('ali', -5), 400);
    shop.later('half a cent', withdraw('ali', 0.5), 400);
    shop.later('amount as text', withdraw('ali', '100'), 400);
    shop.later('unknown account', withdraw('nobody', 100), 404);
    shop.later('old key, new request', withdraw('ali', 1600), 422, withdrawalKey);
    shop.later('same request again', withdraw('ali', 1500), 200, withdrawalKey);
  },

  rules: {
    'One key belongs to one address': async (shop) => {
      await shop.reset({ ali: 10000 });
      const key = await shop.must(deposit('ali', 500));
      await shop.refuses(withdraw('ali', 500), 422, key);
      await shop.holds('after an old key on another address', { ali: 10500 });
    },
  },

  attacks: {
    'Many withdrawals at once': ({ crowd }) => ({
      accounts: { ali: 10000 },
      requests: repeat(crowd, () => withdraw('ali', 6000)),
    }),

    'One deposit, sent again and again': ({ crowd }) => ({
      accounts: { ali: 0 },
      requests: repeat(crowd, () => ({ ...deposit('ali', 5000), key: 'same' })),
    }),

    'One withdrawal, sent again and again': ({ crowd }) => ({
      accounts: { ali: 100000 },
      requests: repeat(crowd, () => ({ ...withdraw('ali', 5000), key: 'same' })),
    }),

    'Money in a circle': ({ crowd, random }) => {
      const names = ['ali', 'sara', 'omid'];
      return {
        accounts: { ali: 10000, sara: 10000, omid: 10000 },
        requests: repeat(crowd, (i) => {
          const from = names[i % 3];
          const to = names[(i + 1 + Math.floor(random() * 2)) % 3];
          return transfer(from, to, someCents(random, 100, 4000));
        }),
      };
    },

    'A transfer to yourself': () => ({
      accounts: { ali: 10000 },
      requests: [transfer('ali', 'ali', 4000)],
    }),

    'Strange amounts': () => ({
      accounts: { ali: 10000, sara: 10000 },
      strange: true,
      requests: STRANGE_AMOUNTS.flatMap((cents) => [withdraw('ali', cents), transfer('ali', 'sara', cents)]),
    }),

    'An old key on a new request': () => ({
      accounts: { ali: 10000 },
      inOrder: true,
      requests: [
        { ...withdraw('ali', 1000), key: 'k1' },
        { ...withdraw('ali', 2000), key: 'k1', reusedKey: true },
      ],
    }),

    'Keys in capital and small letters': () => ({
      accounts: { ali: 0 },
      requests: ['a', 'A', 'b', 'B', 'c', 'C'].map((key) => ({ ...deposit('ali', 500), key })),
    }),

    'Everything at once': ({ crowd, random }) => {
      const names = ['ali', 'sara'];
      const requests = [];
      for (let i = 0; i < crowd; i++) {
        const cents = someCents(random, 100, 6000);
        const account = pick(random, names);
        const other = pick(random, names);
        const request = pick(random, [
          deposit(account, cents),
          withdraw(account, cents),
          transfer(account, other, cents),
        ]);
        const withKey = { ...request, key: `m${i}` };
        requests.push(withKey);
        if (random() < 0.3) requests.push(withKey); // an impatient customer
      }
      return { accounts: { ali: 10000, sara: 5000 }, requests };
    },
  },
};
