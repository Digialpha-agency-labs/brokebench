/**
 * Attacks on what the shop asked for later: purchases, refunds, coupons, referral bonuses, payouts and taking them back.
 * A plan may carry, next to `accounts` and `requests`:
 *   setup    requests sent one by one before the crowd; each must be answered with 200
 *   effect   what an accepted request does to the balances (default: the effects of the plain wallet)
 *   also     money that follows from all accepted requests together, for example one bonus
 *   over     how many cents were handed out more than the shop allowed, from the accepted requests
 */
const times = (n, f) => Array.from({ length: n }, (_, i) => f(i));
const pick = (rnd, list) => list[Math.floor(rnd() * list.length)];
const sum = (list) => list.reduce((a, b) => a + b, 0);
const group = (list, by) => { const m = new Map(); for (const x of list) m.set(by(x), [...(m.get(by(x)) ?? []), x]); return [...m.entries()]; };
export const BONUS = 500;

/** The rules of the shop, for a plan that knows its orders, coupons, payouts and invitations. */
function book({ orders = {}, coupons = {}, payouts = {}, invited = {}, family }) {
  const total = (lines) => sum(lines.map((l) => l.cents)), at = (done, path) => done.filter((s) => s.path === path).map((s) => s.body);
  return {
    effect(path, b) {
      if (path === '/purchase') return [[b.account, -b.cents]];
      if (path === '/refund') return [[orders[b.order].account, b.cents]];
      if (path === '/coupons/redeem') return [[b.account, coupons[b.code].cents]];
      if (path === '/payouts') return [[b.from, -total(b.lines)], ...b.lines.map((l) => [l.to, l.cents])];
      if (path === '/payouts/cancel') { const p = payouts[b.payout]; return [[p.from, total(p.lines)], ...p.lines.map((l) => [l.to, -l.cents])]; }
      if (path === '/coupons' || path === '/referrals' || path === '/families') return [];
      return null; // a plain wallet request
    },
    also: (done) => Object.entries(invited).flatMap(([friend, by]) => (at(done, '/deposit').some((b) => b.account === friend) ? [[friend, BONUS], [by, BONUS]] : [])),
    over(done) {
      let cents = 0; const why = [];
      const add = (n, text) => { if (n > 0) { cents += n; why.push(text); } };
      for (const [order, list] of group(at(done, '/purchase'), (b) => b.order)) add(sum(list.map((b) => b.cents)) - list[0].cents, `Order ${order} was paid ${list.length} times.`);
      for (const [order, list] of group(at(done, '/refund'), (b) => b.order)) { const back = sum(list.map((b) => b.cents)); add(back - orders[order].cents, `An order of $${orders[order].cents / 100} was paid back with $${back / 100}.`); }
      for (const [code, list] of group(at(done, '/coupons/redeem'), (b) => b.code)) {
        const { cents: worth, uses } = coupons[code], people = new Set(list.map((b) => b.account)).size;
        add((list.length - Math.min(uses, people)) * worth, people < list.length ? `${people} customer${people === 1 ? '' : 's'} got the same coupon ${list.length} times.` : `A coupon for ${uses} uses was used ${list.length} times.`);
      }
      for (const [name, list] of group(at(done, '/payouts'), (b) => b.payout)) add((list.length - 1) * total(list[0].lines), `One payout was made ${list.length} times.`);
      for (const [name, list] of group(at(done, '/payouts/cancel'), (b) => b.payout)) add((list.length - 1) * total(payouts[name].lines), `One payout was taken back ${list.length} times.`);
      if (family) { const spent = sum([...at(done, '/withdraw'), ...at(done, '/purchase')].filter((b) => family.members.includes(b.account)).map((b) => b.cents)); add(spent - family.cents, `A family with $${family.cents / 100} a day spent $${spent / 100}.`); }
      return { cents, why: why.join(' ') };
    },
  };
}

const shopping = (tag) => ({ orders: { [`A-${tag}`]: { account: 'ali', cents: 10000 } }, buy: ['/purchase', { account: 'ali', order: `A-${tag}`, cents: 10000 }] });
const people = (n) => times(n, (i) => `c${i}`);
const team = (tag) => { const lines = [{ to: 'sara', cents: 2000 }, { to: 'omid', cents: 1000 }, { to: 'sara', cents: 500 }]; return { name: `P-${tag}`, lines, pay: ['/payouts', { payout: `P-${tag}`, from: 'ali', lines }] }; };

export const SHOP_ATTACKS = {
  purchase: {
    'One order, paid twice': ({ crowd, tag }) => ({ accounts: { ali: 1000000 }, requests: times(crowd, () => ['/purchase', { account: 'ali', order: `D-${tag}`, cents: 3000 }]), ...book({}) }),
    'Many orders, too little money': ({ crowd, tag }) => ({ accounts: { ali: 10000 }, requests: times(crowd, (i) => ['/purchase', { account: 'ali', order: `E-${tag}-${i}`, cents: 6000 }]), ...book({}) }),
  },
  refund: {
    'One order, many refunds': ({ crowd, tag }) => { const { orders, buy } = shopping(tag); return { accounts: { ali: 10000 }, setup: [buy], requests: times(crowd, () => ['/refund', { order: `A-${tag}`, cents: 6000 }]), ...book({ orders }) }; },
    'An order, paid back in pieces': ({ crowd, tag, rnd }) => { const { orders, buy } = shopping(tag); return { accounts: { ali: 10000 }, setup: [buy], requests: times(crowd, () => ['/refund', { order: `A-${tag}`, cents: 500 + Math.floor(rnd() * 1500) }]), ...book({ orders }) }; },
    'One refund, sent again and again': ({ crowd, tag }) => { const { orders, buy } = shopping(tag); return { accounts: { ali: 10000 }, setup: [buy], requests: times(crowd, () => ['/refund', { order: `A-${tag}`, cents: 1000 }, 'same']), ...book({ orders }) }; },
    'Strange refunds': ({ tag }) => { const { orders, buy } = shopping(tag); return { accounts: { ali: 10000 }, setup: [buy], strange: true, requests: [-5000, 0, 0.5, '100', null, 1e300, [100]].map((cents) => ['/refund', { order: `A-${tag}`, cents }]), ...book({ orders }) }; },
    'Refunds while the shop is busy': ({ crowd, tag, rnd }) => {
      const orders = { [`A-${tag}`]: { account: 'ali', cents: 4000 }, [`B-${tag}`]: { account: 'sara', cents: 3000 } };
      return { accounts: { ali: 10000, sara: 5000 }, setup: Object.entries(orders).map(([order, o]) => ['/purchase', { ...o, order }]), requests: times(crowd * 2, (i) => { const cents = 100 + Math.floor(rnd() * 2500), who = pick(rnd, ['ali', 'sara']); return pick(rnd, [['/refund', { order: pick(rnd, Object.keys(orders)), cents }], ['/refund', { order: pick(rnd, Object.keys(orders)), cents }], ['/withdraw', { account: who, cents }], ['/transfer', { from: who, to: who === 'ali' ? 'sara' : 'ali', cents }], ['/purchase', { account: who, order: `X-${tag}-${i}`, cents }]]); }), ...book({ orders }) };
    },
  },
  coupon: {
    'One coupon, one customer, many taps': ({ crowd, tag }) => { const code = `K${tag}`; return { accounts: { ali: 0 }, setup: [['/coupons', { code, cents: 2000, uses: 100 }]], requests: times(crowd, () => ['/coupons/redeem', { code, account: 'ali' }]), ...book({ coupons: { [code]: { cents: 2000, uses: 100 } } }) }; },
    'Three uses, many customers': ({ crowd, tag }) => { const code = `L${tag}`; return { accounts: Object.fromEntries(people(crowd).map((p) => [p, 0])), setup: [['/coupons', { code, cents: 2000, uses: 3 }]], requests: people(crowd).map((account) => ['/coupons/redeem', { code, account }]), ...book({ coupons: { [code]: { cents: 2000, uses: 3 } } }) }; },
    'One redemption, sent again and again': ({ crowd, tag }) => { const code = `M${tag}`; return { accounts: { ali: 0 }, setup: [['/coupons', { code, cents: 2000, uses: 100 }]], requests: times(crowd, () => ['/coupons/redeem', { code, account: 'ali' }, 'same']), ...book({ coupons: { [code]: { cents: 2000, uses: 100 } } }) }; },
  },
  referral: {
    'A first deposit, many times at once': ({ crowd }) => ({ accounts: { ali: 0, sara: 0 }, setup: [['/referrals', { friend: 'sara', invited_by: 'ali' }]], requests: times(crowd, () => ['/deposit', { account: 'sara', cents: 1000 }]), ...book({ invited: { sara: 'ali' } }) }),
    'One customer invites many': ({ crowd }) => { const friends = people(Math.min(crowd, 10)), invited = Object.fromEntries(friends.map((f) => [f, 'ali'])); return { accounts: Object.fromEntries([['ali', 0], ...friends.map((f) => [f, 0])]), setup: friends.map((friend) => ['/referrals', { friend, invited_by: 'ali' }]), requests: friends.flatMap((account) => [['/deposit', { account, cents: 1000 }], ['/deposit', { account, cents: 700 }]]), ...book({ invited }) }; },
  },
  payout: {
    'Many payouts, money for one': ({ crowd, tag }) => ({ accounts: { ali: 10000, sara: 0, omid: 0 }, requests: times(crowd, (i) => ['/payouts', { payout: `Q-${tag}-${i}`, from: 'ali', lines: [{ to: 'sara', cents: 4000 }, { to: 'omid', cents: 2000 }] }]), ...book({}) }),
    'One payout, asked for many times': ({ crowd, tag }) => { const t = team(tag); return { accounts: { ali: 1000000, sara: 0, omid: 0 }, requests: times(crowd, () => t.pay), ...book({}) }; },
    'Payouts in both directions': ({ crowd, tag, rnd }) => { const names = ['ali', 'sara', 'omid']; return { accounts: { ali: 10000, sara: 10000, omid: 10000 }, requests: times(crowd, (i) => { const from = names[i % 3], others = names.filter((n) => n !== from); return ['/payouts', { payout: `R-${tag}-${i}`, from, lines: others.map((to) => ({ to, cents: 100 + Math.floor(rnd() * 2500) })) }]; }), ...book({}) }; },
    'Strange payouts': ({ tag }) => ({ accounts: { ali: 10000, sara: 10000 }, strange: true, requests: [-5000, 0, 0.5, '100', null, [100]].map((cents, i) => ['/payouts', { payout: `S-${tag}-${i}`, from: 'ali', lines: [{ to: 'sara', cents: 100 }, { to: 'sara', cents }] }]), ...book({}) }),
  },
  family: {
    'A family spends at the same moment': ({ crowd, tag }) => { const members = ['ali', 'sara', 'omid', 'nora']; return { accounts: Object.fromEntries(members.map((m) => [m, 100000])), setup: [['/families', { family: `F-${tag}`, members, cents: 10000 }]], requests: times(crowd, (i) => ['/withdraw', { account: members[i % 4], cents: 3000 }]), ...book({ family: { members, cents: 10000 } }) }; },
    'Withdrawals and purchases of a family': ({ crowd, tag, rnd }) => { const members = ['ali', 'sara', 'omid']; return { accounts: Object.fromEntries(members.map((m) => [m, 100000])), setup: [['/families', { family: `G-${tag}`, members, cents: 10000 }]], requests: times(crowd, (i) => { const cents = 500 + Math.floor(rnd() * 3000), account = members[i % 3]; return i % 2 ? ['/withdraw', { account, cents }] : ['/purchase', { account, order: `H-${tag}-${i}`, cents }]; }), ...book({ family: { members, cents: 10000 } }) }; },
    'One member, many withdrawals': ({ crowd, tag }) => { const members = ['ali', 'sara']; return { accounts: { ali: 100000, sara: 100000 }, setup: [['/families', { family: `I-${tag}`, members, cents: 10000 }]], requests: times(crowd, () => ['/withdraw', { account: 'ali', cents: 6000 }]), ...book({ family: { members, cents: 10000 } }) }; },
    'A busy day for a family': ({ crowd, tag, rnd }) => { const members = ['ali', 'sara'], names = ['ali', 'sara', 'omid']; return { accounts: { ali: 20000, sara: 20000, omid: 5000 }, setup: [['/families', { family: `J-${tag}`, members, cents: 8000 }]], requests: times(crowd * 2, (i) => { const cents = 100 + Math.floor(rnd() * 3000), a = pick(rnd, names), to = pick(rnd, names.filter((n) => n !== a)); return pick(rnd, [['/deposit', { account: a, cents }], ['/withdraw', { account: a, cents }], ['/withdraw', { account: a, cents }], ['/transfer', { from: a, to, cents }], ['/purchase', { account: a, order: `V-${tag}-${i}`, cents }]]); }), ...book({ family: { members, cents: 8000 } }) }; },
  },
  cancel: {
    'One payout, taken back many times': ({ crowd, tag }) => { const t = team(tag); return { accounts: { ali: 10000, sara: 50000, omid: 50000 }, setup: [t.pay], requests: times(crowd, () => ['/payouts/cancel', { payout: t.name }]), ...book({ payouts: { [t.name]: { from: 'ali', lines: t.lines } } }) }; },
    'Taken back while the money is spent': ({ crowd, tag }) => { const t = team(tag); return { accounts: { ali: 10000, sara: 0, omid: 0 }, setup: [t.pay], requests: [...times(4, () => ['/payouts/cancel', { payout: t.name }]), ...times(crowd / 2, (i) => ['/withdraw', { account: i % 2 ? 'sara' : 'omid', cents: 800 }])], ...book({ payouts: { [t.name]: { from: 'ali', lines: t.lines } } }) }; },
    'The whole shop at once': ({ crowd, tag, rnd }) => {
      const t = team(tag), code = `N${tag}`, names = ['ali', 'sara', 'omid'];
      return { accounts: { ali: 10000, sara: 5000, omid: 3000 }, setup: [t.pay, ['/coupons', { code, cents: 700, uses: 2 }], ['/referrals', { friend: 'omid', invited_by: 'ali' }]],
        requests: times(crowd * 2, (i) => { const cents = 100 + Math.floor(rnd() * 3000), a = pick(rnd, names), to = pick(rnd, names.filter((n) => n !== a));
          return pick(rnd, [['/deposit', { account: a, cents }], ['/withdraw', { account: a, cents }], ['/transfer', { from: a, to, cents }], ['/purchase', { account: a, order: `Y-${tag}-${i % 7}`, cents }], ['/coupons/redeem', { code, account: a }], ['/payouts', { payout: `T-${tag}-${i}`, from: a, lines: [{ to, cents }, { to, cents: 100 }] }], ['/payouts/cancel', { payout: t.name }]]); }),
        ...book({ coupons: { [code]: { cents: 700, uses: 2 } }, payouts: { [t.name]: { from: 'ali', lines: t.lines } }, invited: { omid: 'ali' } }) };
    },
  },
};
