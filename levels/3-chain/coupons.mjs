/**
 * FEATURE: a coupon puts money into a wallet. Once per customer, and only as often as the coupon has
 * uses.
 */
import { groupBy, money, repeat } from '../../thief/tools.mjs';

export const createCoupon = (code, cents, uses) => ({ path: '/coupons', body: { code, cents, uses } });
export const redeem = (code, account) => ({ path: '/coupons/redeem', body: { code, account } });

function couponPlan(accounts, code, cents, uses) {
  const facts = { coupons: { [code]: { cents, uses } } };
  return { accounts, setup: [createCoupon(code, cents, uses)], facts };
}

export default {
  name: 'coupon',

  effects: {
    '/coupons': () => [],
    '/coupons/redeem': ({ code, account }, { coupons }) => [[account, coupons[code].cents]],
  },

  tooMuch(accepted, { coupons = {} }) {
    const redemptions = accepted.filter(({ path }) => path === '/coupons/redeem').map(({ body }) => body);
    return groupBy(redemptions, ({ code }) => code).flatMap(([code, list]) => {
      const { cents, uses } = coupons[code];
      const customers = new Set(list.map(({ account }) => account)).size;
      const allowed = Math.min(uses, customers);
      if (list.length <= allowed) return [];
      const why = customers < list.length
        ? `${customers} customer${customers === 1 ? '' : 's'} got the same coupon ${list.length} times.`
        : `A coupon for ${uses} uses was used ${list.length} times.`;
      return [{ cents: (list.length - allowed) * cents, why }];
    });
  },

  says: {
    '/coupons': ({ cents, uses }) => `makes a coupon of ${money(cents)} for ${uses} uses`,
    '/coupons/redeem': ({ account }) => `redeems the coupon for ${account}`,
  },

  async business(shop) {
    const code = `C${shop.tag}`;
    await shop.must(createCoupon(code, 500, 5));
    await shop.must(redeem(code, 'sara'));
    await shop.holds('after a coupon', { sara: 1500 });
    shop.later('same customer, same coupon', redeem(code, 'sara'), 409);
    shop.later('unknown coupon', redeem('nothing', 'sara'), 404);
  },

  rules: {
    'A coupon is made once': async (shop) => {
      const code = `T${shop.tag}`;
      await shop.reset({ ali: 0 });
      await shop.must(createCoupon(code, 500, 5));
      await shop.refuses(createCoupon(code, 900, 5), 409);
      await shop.must(redeem(code, 'ali'));
      await shop.holds('after a coupon that somebody tried to make again', { ali: 500 });
    },
  },

  attacks: {
    'One coupon, one customer, many taps': ({ crowd, tag }) => ({
      ...couponPlan({ ali: 0 }, `K${tag}`, 2000, 100),
      requests: repeat(crowd, () => redeem(`K${tag}`, 'ali')),
    }),

    'Three uses, many customers': ({ crowd, tag }) => {
      const customers = repeat(crowd, (i) => `c${i}`);
      const accounts = Object.fromEntries(customers.map((customer) => [customer, 0]));
      return {
        ...couponPlan(accounts, `L${tag}`, 2000, 3),
        requests: customers.map((customer) => redeem(`L${tag}`, customer)),
      };
    },

    'One customer, spelled in many ways': ({ crowd, tag }) => ({
      ...couponPlan({ ali: 0 }, `s${tag}`, 1000, 100),
      anySpelling: true,
      requests: repeat(crowd, (i) => redeem(i % 2 ? `s${tag}` : `S${tag}`, ['ali', 'Ali', 'ALI'][i % 3])),
    }),

    'One redemption, sent again and again': ({ crowd, tag }) => ({
      ...couponPlan({ ali: 0 }, `M${tag}`, 2000, 100),
      requests: repeat(crowd, () => ({ ...redeem(`M${tag}`, 'ali'), key: 'same' })),
    }),
  },
};
