/** FEATURE: the shop gives back an order, or a part of it, and never more than was paid. */
import { purchase } from '../../shops/purchases.mjs';
import { transfer, withdraw } from '../../thief/plain-wallet.mjs';
import { groupBy, money, pick, repeat, someCents, STRANGE_AMOUNTS, sum } from '../../thief/tools.mjs';

const refund = (order, cents) => ({ path: '/refund', body: { order, cents } });

/** Ali has paid one order of $100. All his money is in it. */
function oneOrder(tag) {
  const order = `A-${tag}`;
  return {
    order,
    plan: {
      accounts: { ali: 10000 },
      setup: [purchase('ali', order, 10000)],
      facts: { orders: { [order]: { account: 'ali', cents: 10000 } } },
    },
  };
}

export default {
  name: 'refund',

  effects: {
    '/refund': ({ order, cents }, { orders }) => [[orders[order].account, cents]],
  },

  tooMuch(accepted, { orders = {} }) {
    const refunds = accepted.filter(({ path }) => path === '/refund').map(({ body }) => body);
    return groupBy(refunds, ({ order }) => order)
      .map(([order, list]) => ({ paid: orders[order].cents, back: sum(list.map(({ cents }) => cents)) }))
      .filter(({ paid, back }) => back > paid)
      .map(({ paid, back }) => ({
        cents: back - paid,
        why: `An order of $${paid / 100} was paid back with $${back / 100}.`,
      }));
  },

  says: {
    '/refund': ({ cents }) => `asks ${money(cents)} of the order back`,
  },

  /** Continues after the business of purchases.mjs: ali has paid $30 and holds $70. */
  async business(shop) {
    const order = `O${shop.tag}`;
    await shop.must(refund(order, 1000));
    await shop.holds('after a refund', { ali: 8000 });
    await shop.must(refund(order, 1000));
    await shop.holds('after a refund', { ali: 9000 });
    shop.later('refund of more than is left', refund(order, 1001), 409);
    shop.later('refund of an unknown order', refund('nothing', 5), 404);
  },

  attacks: {
    'One order, many refunds': ({ crowd, tag }) => {
      const { order, plan } = oneOrder(tag);
      return { ...plan, requests: repeat(crowd, () => refund(order, 6000)) };
    },

    'An order, paid back in pieces': ({ crowd, tag, random }) => {
      const { order, plan } = oneOrder(tag);
      return { ...plan, requests: repeat(crowd, () => refund(order, someCents(random, 500, 1500))) };
    },

    'One refund, sent again and again': ({ crowd, tag }) => {
      const { order, plan } = oneOrder(tag);
      return { ...plan, requests: repeat(crowd, () => ({ ...refund(order, 1000), key: 'same' })) };
    },

    'Strange refunds': ({ tag }) => {
      const { order, plan } = oneOrder(tag);
      return { ...plan, strange: true, requests: STRANGE_AMOUNTS.map((cents) => refund(order, cents)) };
    },

    'Refunds while the shop is busy': ({ crowd, tag, random }) => {
      const orders = {
        [`A-${tag}`]: { account: 'ali', cents: 4000 },
        [`B-${tag}`]: { account: 'sara', cents: 3000 },
      };
      const names = Object.keys(orders);
      return {
        accounts: { ali: 10000, sara: 5000 },
        setup: Object.entries(orders).map(([order, { account, cents }]) => purchase(account, order, cents)),
        facts: { orders },
        requests: repeat(crowd * 2, (i) => {
          const cents = someCents(random, 100, 2500);
          const account = pick(random, ['ali', 'sara']);
          return pick(random, [
            refund(pick(random, names), cents),
            refund(pick(random, names), cents), // twice in the list: half of the crowd wants money back
            withdraw(account, cents),
            transfer(account, account === 'ali' ? 'sara' : 'ali', cents),
            purchase(account, `X-${tag}-${i}`, cents),
          ]);
        }),
      };
    },
  },
};
