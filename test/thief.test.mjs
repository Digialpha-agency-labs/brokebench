import assert from 'node:assert/strict';
import { test } from 'node:test';
import { rob } from '../thief/thief.mjs';
import { startWallet } from '../demo/wallet.mjs';

async function robWalletWith(bug, { timeout, patience, ...manners } = {}) {
  const wallet = await startWallet({ bug, ...manners });
  try {
    return await rob(wallet.address, { rounds: 3, ...(timeout && { timeout, patience }) });
  } finally {
    wallet.stop();
  }
}

const robbedBy = ({ results }) => results.filter((result) => result.robbed).map((result) => result.attack);

test('a correct wallet loses nothing', async () => {
  const result = await robWalletWith(null);
  assert.equal(result.verdict, 'nothing stolen');
});

test('a wallet that checks first and pays later is robbed by withdrawals at the same moment', async () => {
  const result = await robWalletWith('check then pay');
  assert.equal(result.verdict, 'robbed');
  assert.ok(robbedBy(result).includes('Many withdrawals at once'));
  assert.ok(result.worstRound > 0);
});

test('a wallet that forgets its keys pays the same request twice', async () => {
  const result = await robWalletWith('forgets keys');
  assert.ok(robbedBy(result).includes('One withdrawal, sent again and again'));
});

test('a correct wallet that is too slow for its customers is not accused', async () => {
  const result = await robWalletWith(null, { delay: 10, timeout: 60, patience: 5000 });
  assert.ok(result.timeouts > 0, 'nobody had to wait, so this test proves nothing');
  assert.deepEqual(robbedBy(result), []);
});

test('an old request that does not end stops the thief: no verdict', async () => {
  const result = await robWalletWith(null, { delay: 300, timeout: 50, patience: 200 });
  assert.equal(result.verdict, 'no verdict');
  assert.match(result.stopped, /had not ended/);
  assert.ok(result.results.every(({ perRound }) => perRound.every(({ rules }) => !rules.length)));
});

test('a wallet that says 201 for "done" breaks the API, but nothing is stolen', async () => {
  const result = await robWalletWith(null, { done: 201 });
  assert.equal(result.verdict, 'rule broken');
  assert.equal(result.worstRound, 0);
  assert.match(result.results[0].why, /answered 201, the API says 200/);
});
