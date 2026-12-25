// Who was first? Only the answers decide, never the order in which the attack wrote its requests down.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import referrals, { invite } from '../levels/3-chain/referrals.mjs';
import purchases, { purchase } from '../shops/purchases.mjs';
import { judge } from '../thief/referee.mjs';
import plainWallet, { deposit } from '../thief/plain-wallet.mjs';

const features = [plainWallet, purchases, referrals];
const said = (status) => (request, sentAt, answeredAt) => ({
  ...request, key: JSON.stringify(request), status, sentAt, answeredAt,
});
const yes = said(200);

function lostWith(sent, holds, opening = { ali: 0, omid: 0, sara: 0, nora: 0 }) {
  const plan = { accounts: opening };
  const verdict = judge({ plan, sent, state: { accounts: { ...opening, ...holds } }, features });
  return { lost: verdict.lost, rules: verdict.breaches.map(({ rule }) => rule) };
}

// In the plan ali is always written down first.
const omidFirst = [
  yes(deposit('sara', 1000), 0, 9),
  yes(invite('sara', 'ali'), 5, 6),
  yes(invite('sara', 'omid'), 0, 4),
];
const together = [
  yes(deposit('sara', 1000), 0, 9),
  yes(invite('sara', 'ali'), 0, 6),
  yes(invite('sara', 'omid'), 0, 4),
];

test('the inviter who was told yes first is paid: no robbery, whatever the plan says', () => {
  assert.deepEqual(lostWith(omidFirst, { sara: 1500, omid: 500 }), { lost: 0, rules: ['forbidden'] });
});

test('the inviter who was told yes second is paid: robbed', () => {
  // Money at the wrong person counts on both sides: 500 too much for ali, 500 missing for omid.
  assert.equal(lostWith(omidFirst, { sara: 1500, ali: 500 }).lost, 1000);
});

test('the answers show no order: either may be paid, but not both, not a third one, not nobody', () => {
  const clean = { lost: 0, rules: ['forbidden'] };
  assert.deepEqual(lostWith(together, { sara: 1500, ali: 500 }), clean);
  assert.deepEqual(lostWith(together, { sara: 1500, omid: 500 }), clean);
  assert.equal(lostWith(together, { sara: 1500, ali: 500, omid: 500 }).lost, 500);
  assert.equal(lostWith(together, { sara: 1500, nora: 500 }).lost, 1000);
  assert.equal(lostWith(together, { sara: 1500 }).lost, 500);
});

test('a friend with one inviter is not mixed up with a friend with two', () => {
  const sent = [...together, yes(invite('nora', 'ali'), 0, 3), yes(deposit('nora', 1000), 0, 9)];
  assert.equal(lostWith(sent, { sara: 1500, nora: 1500, ali: 500, omid: 500 }).lost, 0);
  assert.equal(lostWith(sent, { sara: 1500, nora: 1500, ali: 1000 }).lost, 0);
  assert.equal(lostWith(sent, { sara: 1500, nora: 1500, omid: 1000 }).lost, 1000);
});

test('the same invitation sent twice counts from the first time it was sent', () => {
  const again = [yes(invite('sara', 'ali'), 0, 9), ...omidFirst];
  assert.equal(lostWith(again, { sara: 1500, ali: 500 }).lost, 0);
});

test('an order paid twice: the payment that was answered first is the right one', () => {
  const opening = { ali: 9000, omid: 9000 };
  const payments = (sentAt) => [
    yes(purchase('ali', 'A-1', 3000), sentAt, 9),
    yes(purchase('omid', 'A-1', 1000), 0, 4),
  ];
  const holds = { ali: 6000, omid: 8000 };
  assert.equal(lostWith(payments(5), holds, opening).lost, 3000);
  assert.equal(lostWith(payments(0), holds, opening).lost, 1000);
});
