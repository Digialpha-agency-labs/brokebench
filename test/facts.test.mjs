// The numbers in README and page are the ones in the saved files.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { facts, wrong } from '../scripts/facts.mjs';

const counted = facts();

test('every counted number stands in the texts', () => assert.deepEqual(wrong(counted), []));

test('a number that is no longer true is found', () => {
  const problems = wrong({ ...counted, clean: counted.clean - 1, changed: [0, 1] });
  assert.ok(problems.some((problem) => problem.includes('**78 lost nothing**')));
  assert.ok(problems.includes('not true: no verdict changed'));
});
