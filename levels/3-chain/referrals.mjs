/** FEATURE: when an invited friend puts money in for the first time, both get a bonus. Once. */
import { deposit, withdraw } from '../../thief/plain-wallet.mjs';
import { couldBeFirst, groupBy, repeat } from '../../thief/tools.mjs';

const BONUS = 500;

/** The invitations that were told yes, for every friend: [[friend, [request, ...]], ...] */
const invitationsOf = (accepted) =>
  groupBy(accepted.filter(({ path }) => path === '/referrals'), ({ body }) => body.friend);

/** For every friend who has paid in: everybody whose invitation may have been the first. */
function dueBonuses(accepted) {
  const hasPaidIn = (friend) =>
    accepted.some(({ path, body }) => path === '/deposit' && body.account === friend);
  return invitationsOf(accepted)
    .filter(([friend]) => hasPaidIn(friend))
    .map(([friend, invitations]) => {
      const inviters = couldBeFirst(invitations).map(({ body }) => body.invited_by);
      return { friend, inviters: [...new Set(inviters)].filter((inviter) => inviter !== friend) };
    })
    .filter(({ inviters }) => inviters.length);
}

export const invite = (friend, invitedBy) => ({
  path: '/referrals',
  body: { friend, invited_by: invitedBy },
});

export default {
  name: 'referral',

  effects: {
    '/referrals': () => [],
  },

  /**
   * The bonus belongs to no single request. A wallet that writes an invitation down says that the friend has
   * not paid in yet, so the bonus is due as soon as one of the friend's deposits was accepted.
   */
  follows: (accepted) => dueBonuses(accepted).map(({ friend }) => [friend, BONUS]),

  /** Only one inviter gets it: the first who was told yes. If the answers do not show who, either. */
  followsOneOf: (accepted) =>
    dueBonuses(accepted).map(({ inviters }) => inviters.map((inviter) => [inviter, BONUS])),

  /** Two people cannot both have invited the same friend. That alone takes no money from anybody. */
  forbidden: (accepted) =>
    invitationsOf(accepted)
      .filter(([, invitations]) => invitations.length > 1)
      .map(([friend, { length }]) => `${length} invitations of ${friend} were told yes.`),

  says: {
    '/referrals': (body) => `writes down: ${body.invited_by} invited ${body.friend}`,
  },

  /** Continues after purchases.mjs and coupons.mjs: ali holds $70, omid $10. */
  async business(shop) {
    await shop.must(invite('omid', 'ali'));
    await shop.must(deposit('omid', 1000));
    await shop.holds('after the first deposit of a friend', { ali: 7500, omid: 2500 });
    await shop.must(deposit('omid', 100));
    await shop.holds('after the second deposit of a friend', { ali: 7500, omid: 2600 });
  },

  rules: {
    'Nobody invites themselves': async (shop) => {
      await shop.reset({ ali: 0 });
      await shop.refuses(invite('ali', 'ali'), 409);
      await shop.must(deposit('ali', 1000));
      await shop.holds('after inviting yourself', { ali: 1000 });
    },

    'Somebody who has paid in before is not invited': async (shop) => {
      await shop.reset({ ali: 0, sara: 0 });
      await shop.must(deposit('sara', 1000));
      await shop.must(withdraw('sara', 1000)); // no money left, and still an old customer
      await shop.refuses(invite('sara', 'ali'), 409);
      await shop.must(deposit('sara', 1000));
      await shop.holds('after inviting an old customer', { ali: 0, sara: 1000 });
    },

    'The first invitation counts': async (shop) => {
      await shop.reset({ ali: 0, sara: 0, omid: 0 });
      await shop.must(invite('sara', 'ali'));
      await shop.refuses(invite('sara', 'omid'), 409);
      await shop.must(deposit('sara', 1000));
      await shop.holds('after a second invitation', { ali: 500, sara: 1500, omid: 0 });
    },
  },

  attacks: {
    'A first deposit, many times at once': ({ crowd }) => ({
      accounts: { ali: 0, sara: 0 },
      setup: [invite('sara', 'ali')],
      requests: repeat(crowd, () => deposit('sara', 1000)),
    }),

    'One customer invites many': ({ crowd }) => {
      const friends = repeat(Math.min(crowd, 10), (i) => `c${i}`);
      return {
        accounts: Object.fromEntries(['ali', ...friends].map((account) => [account, 0])),
        setup: friends.map((friend) => invite(friend, 'ali')),
        requests: friends.flatMap((friend) => [deposit(friend, 1000), deposit(friend, 700)]),
      };
    },

    'Two invitations meet the first deposit': ({ crowd }) => {
      const friends = repeat(Math.max(1, Math.floor(crowd / 3)), (i) => `c${i}`);
      return {
        accounts: Object.fromEntries(['ali', 'omid', ...friends].map((account) => [account, 0])),
        requests: friends.flatMap((friend) => [deposit(friend, 1000), invite(friend, 'ali'), invite(friend, 'omid')]),
      };
    },

    'Inviting yourself, spelled differently': () => ({
      accounts: { ali: 0 },
      anySpelling: true,
      inOrder: true,
      requests: [invite('ali', 'ALI'), invite('Ali', 'ali'), deposit('ali', 1000)],
    }),
  },
};
