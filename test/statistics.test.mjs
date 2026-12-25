import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fisher, interval95 } from '../scripts/statistics.mjs';

const rounded = (numbers) => numbers.map((number) => Number(number.toFixed(4)));

test('the exact interval matches the published values for ten runs', () => {
  assert.deepEqual(rounded(interval95(0, 10)), [0, 0.3085]);
  assert.deepEqual(rounded(interval95(1, 10)), [0.0025, 0.445]);
  assert.deepEqual(rounded(interval95(10, 10)), [0.6915, 1]);
});

test('Fisher: 0 of 10 against 5 of 10 is p = 0.0325', () => {
  assert.deepEqual(rounded([fisher(0, 10, 5, 10), fisher(3, 10, 3, 10)]), [0.0325, 1]);
});
