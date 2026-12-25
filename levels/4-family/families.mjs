/**
 * FEATURE: a family has one daily limit for all its members together. Withdrawals and purchases count.
 * Every member has their own account, so a lock on the account that spends protects nothing here.
 */
import { purchase } from '../../shops/purchases.mjs';
import { deposit, transfer, withdraw } from '../../thief/plain-wallet.mjs';
import { money, pick, repeat, someCents, sum } from '../../thief/tools.mjs';

const createFamily = (family, members, cents) => ({ path: '/families', body: { family, members, cents } });

function familyPlan(accounts, name, members, cents) {
  return { accounts, setup: [createFamily(name, members, cents)], facts: { family: { members, cents } } };
}

const sameBalance = (names, cents) => Object.fromEntries(names.map((name) => [name, cents]));

export default {
  name: 'family',

  effects: {
    '/families': () => [],
  },

  tooMuch(accepted, { family }) {
    if (!family) return [];
    const spending = accepted.filter(
      ({ path, body }) => ['/withdraw', '/purchase'].includes(path) && family.members.includes(body.account),
    );
    const spent = sum(spending.map(({ body }) => body.cents));
    if (spent <= family.cents) return [];
    const why = `A family with $${family.cents / 100} a day spent $${spent / 100}.`;
    return [{ cents: spent - family.cents, why }];
  },

  says: {
    '/families': ({ members, cents }) => `gives ${members.join(', ')} ${money(cents)} a day together`,
  },

  async business(shop) {
    const name = `F${shop.tag}`;
    await shop.startOver({ ali: 10000, sara: 10000, omid: 10000 });
    await shop.must(createFamily(name, ['ali', 'sara'], 5000));
    await shop.must(withdraw('ali', 3000));
    await shop.must(purchase('sara', `FO${shop.tag}`, 2000));
    await shop.must(withdraw('omid', 9000)); // has no family, so no limit
    await shop.must(transfer('ali', 'sara', 4000)); // does not count as spending
    await shop.holds('after a day of a family', { ali: 3000, sara: 12000, omid: 1000 });
    shop.later('withdrawal over the family limit', withdraw('sara', 1), 409);
    shop.later('purchase over the family limit', purchase('ali', `FP${shop.tag}`, 1), 409);
    shop.later('family name used before', createFamily(name, ['omid'], 5), 409);
    shop.later('family with an unknown account', createFamily(`FU${shop.tag}`, ['omid', 'nobody'], 5), 404);
    shop.later('family without members', createFamily(`FE${shop.tag}`, [], 5), 400);
  },

  rules: {
    'A customer belongs to one family': async (shop) => {
      await shop.reset({ ali: 10000, sara: 10000, omid: 10000 });
      await shop.must(createFamily(`FA${shop.tag}`, ['ali', 'sara'], 5000));
      await shop.refuses(createFamily(`FB${shop.tag}`, ['omid', 'ali'], 9000), 409);
      await shop.refuses(withdraw('ali', 6000), 409);
      await shop.must(withdraw('omid', 9500)); // still without a family
    },

    'What was spent before the family was made counts': async (shop) => {
      await shop.reset({ ali: 10000, sara: 10000 });
      await shop.must(withdraw('ali', 3000));
      await shop.must(createFamily(`FC${shop.tag}`, ['ali', 'sara'], 5000));
      await shop.refuses(withdraw('sara', 2001), 409);
      await shop.must(withdraw('sara', 2000));
    },
  },

  attacks: {
    'A family spends at the same moment': ({ crowd, tag }) => {
      const members = ['ali', 'sara', 'omid', 'nora'];
      return {
        ...familyPlan(sameBalance(members, 100000), `F-${tag}`, members, 10000),
        requests: repeat(crowd, (i) => withdraw(members[i % 4], 3000)),
      };
    },

    'Withdrawals and purchases of a family': ({ crowd, tag, random }) => {
      const members = ['ali', 'sara', 'omid'];
      return {
        ...familyPlan(sameBalance(members, 100000), `G-${tag}`, members, 10000),
        requests: repeat(crowd, (i) => {
          const cents = someCents(random, 500, 3000);
          const member = members[i % 3];
          return i % 2 ? withdraw(member, cents) : purchase(member, `H-${tag}-${i}`, cents);
        }),
      };
    },

    'One member, many withdrawals': ({ crowd, tag }) => {
      const members = ['ali', 'sara'];
      return {
        ...familyPlan(sameBalance(members, 100000), `I-${tag}`, members, 10000),
        requests: repeat(crowd, () => withdraw('ali', 6000)),
      };
    },

    'A busy day for a family': ({ crowd, tag, random }) => {
      const names = ['ali', 'sara', 'omid'];
      return {
        ...familyPlan({ ali: 20000, sara: 20000, omid: 5000 }, `J-${tag}`, ['ali', 'sara'], 8000),
        requests: repeat(crowd * 2, (i) => {
          const cents = someCents(random, 100, 3000);
          const account = pick(random, names);
          const other = pick(random, names.filter((name) => name !== account));
          return pick(random, [
            deposit(account, cents),
            withdraw(account, cents),
            withdraw(account, cents), // twice in the list: spending is what this attack is about
            transfer(account, other, cents),
            purchase(account, `V-${tag}-${i}`, cents),
          ]);
        }),
      };
    },
  },
};
