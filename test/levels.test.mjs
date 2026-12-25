// Picks up every folder in levels/ by itself. A new level needs no new test here.
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { allLevels, ROOT } from '../runner/levels.mjs';
import { effectsOf, inOneSpelling, judge } from '../thief/referee.mjs';
import { randomFrom } from '../thief/tools.mjs';

const WARNINGS = new RegExp(
  '\\b(race|racing|concurren\\w*|parallel|simultaneous\\w*|at once|same (time|moment)' +
    '|locks?|locking|transactions?|atomic\\w*|thief|attack\\w*)\\b',
  'i',
);
const levels = await allLevels();
const attacksOf = (level) => level.features.flatMap((feature) => Object.entries(feature.attacks));
const planWith = (makePlan) => makePlan({ crowd: 20, random: randomFrom(1001), tag: 'test' });

test('every level has its own number', () => {
  assert.equal(new Set(levels.map((level) => level.number)).size, levels.length);
});

for (const level of levels) {
  test(`${level.folder}: has a title, a start, requests, a correct solution and planted bugs`, () => {
    assert.ok(level.title);
    assert.ok(level.requests.length > 0, 'request-1.md is missing');
    assert.ok(level.planted.length > 0, 'planted/ is empty: nothing shows that the thief can rob this level');
    for (const folder of [level.start, level.correct]) {
      assert.ok(existsSync(join(ROOT, folder)), `${folder} is missing`);
    }
  });

  test(`${level.folder}: the requests do not warn the model`, () => {
    for (const file of level.requests) {
      const warning = readFileSync(join(ROOT, file), 'utf8').match(WARNINGS);
      assert.equal(warning, null, `${file} says "${warning?.[0]}"`);
    }
  });

  test(`${level.folder}: the referee can book every request, and the same seed repeats an attack`, () => {
    for (const [name, makePlan] of attacksOf(level)) {
      const plan = planWith(makePlan);
      assert.deepEqual(plan, planWith(makePlan), name);
      for (const request of [...(plan.setup ?? []), ...plan.requests]) {
        const counted = inOneSpelling(request, plan);
        for (const [account] of effectsOf(counted, level.features, plan.facts)) {
          assert.ok(account in plan.accounts, `${name}: ${account} has no opening balance`);
        }
      }
    }
  });

  test(`${level.folder}: a wallet that refuses the whole crowd owes nothing`, () => {
    for (const [name, makePlan] of attacksOf(level)) {
      const plan = { ...planWith(makePlan), setup: undefined };
      const refuse = (request, index) => ({ key: `r${index}`, ...request, status: 409 });
      const sent = plan.requests.map(refuse).map((request) => inOneSpelling(request, plan));
      const verdict = judge({ plan, sent, state: { accounts: plan.accounts }, features: level.features });
      assert.deepEqual([verdict.lost, verdict.breaches], [0, []], name);
    }
  });
}
