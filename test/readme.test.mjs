// The example in the README really runs.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { startWallet } from '../demo/wallet.mjs';

test('the five lines in the README rob a wallet', async () => {
  const readme = readFileSync(new URL('../README.md', import.meta.url), 'utf8');
  const [, example] = /```js\n([^]*?)```/.exec(readme);
  const wallet = await startWallet({ bug: 'check then pay' });
  const code = example
    .replace("'./thief/thief.mjs'", JSON.stringify(new URL('../thief/thief.mjs', import.meta.url).href))
    .replace('http://127.0.0.1:4100', wallet.address);
  const printed = [];
  const log = console.log;
  console.log = (...values) => printed.push(values.join(' '));
  try {
    await import(`data:text/javascript,${encodeURIComponent(code)}`);
  } finally {
    console.log = log;
    wallet.stop();
  }
  assert.match(printed.join('\n'), /robbed/);
});
