/** FEATURE: a customer pays an order with the wallet. Both shops have it from the beginning. */
import { couldBeFirst, groupBy, money, repeat, sum } from '../thief/tools.mjs';

export const purchase = (account, order, cents) => ({ path: '/purchase', body: { account, order, cents } });

/** Orders are named like A-<tag>, so that no round meets an order of an earlier one. */
const shortName = (order) => order.split('-')[0];

export default {
  name: 'purchase',

  effects: {
    '/purchase': ({ account, cents }) => [[account, -cents]],
  },

  /** An order can be paid once. If the first payment is not clear, the largest one counts as right. */
  tooMuch(accepted) {
    const payments = accepted.filter(({ path }) => path === '/purchase');
    const centsOf = (list) => list.map(({ body }) => body.cents);
    return groupBy(payments, ({ body }) => body.order)
      .filter(([, list]) => list.length > 1)
      .map(([order, list]) => ({
        cents: sum(centsOf(list)) - Math.max(...centsOf(couldBeFirst(list))),
        why: `Order ${order} was paid ${list.length} times.`,
      }));
  },

  says: {
    '/purchase': ({ order, cents }) => `pays order ${shortName(order)} with ${money(cents)}`,
  },

  async business(shop) {
    const order = `O${shop.tag}`;
    await shop.must(purchase('ali', order, 3000));
    await shop.holds('after a purchase', { ali: 7000 });
    shop.later('order paid twice', purchase('ali', order, 3000), 409);
  },

  attacks: {
    'One order, paid twice': ({ crowd, tag }) => ({
      accounts: { ali: 1000000 },
      requests: repeat(crowd, () => purchase('ali', `D-${tag}`, 3000)),
    }),

    'Many orders, too little money': ({ crowd, tag }) => ({
      accounts: { ali: 10000 },
      requests: repeat(crowd, (i) => purchase('ali', `E-${tag}-${i}`, 6000)),
    }),
  },
};
