/**
 * PROVE: checks the benchmark itself, before any model runs. Inside the box:
 *
 *   node runner/prove.mjs 2          everything about level 2
 *   node runner/prove.mjs 2 no-lock  only this one, or several names
 *
 * For every level: the start code and the correct solution stay clean with three seeds, every planted bug is
 * robbed, every broken rule is noticed, and code without the new feature "did not work". One wrong line and
 * the exit code is 1.
 */
import { spawnSync } from 'node:child_process';
import { findLevel } from './levels.mjs';

const SEEDS = [1, 2, 3];
const CLEAN = 0;
const ROBBED = 1;
const DID_NOT_WORK = 3;
const RULE_BROKEN = 4;

const [number, ...only] = process.argv.slice(2);
const level = await findLevel(number);
const cases = [];
const add = (label, wanted, ...options) => cases.push({ label: `${level.folder}-${label}`, wanted, options });

for (const seed of SEEDS) {
  if (!level.startIsEmpty) add(`start-code-seed${seed}`, CLEAN, '--existing-only', '--seed', seed);
  add(`correct-seed${seed}`, CLEAN, '--seed', seed, level.correct);
}
add('not-built', DID_NOT_WORK);
for (const { name, path } of level.clean) add(`clean-${name}`, CLEAN, level.correct, path);
for (const { name, path } of level.rules) add(`rule-${name}`, RULE_BROKEN, level.correct, path);
for (const { name, path } of level.planted) add(name, ROBBED, level.correct, path);
for (const { name, path } of level.broken) add(`broken-${name}`, DID_NOT_WORK, level.correct, path);
const hidden = level.planted.filter(({ name }) => level.hiddenByOneWorker?.includes(name));
for (const { name, path } of hidden) add(`${name}-one-worker`, CLEAN, '--workers', 1, level.correct, path);

let unexpected = 0;
const isAskedFor = ({ label }) => !only.length || only.includes(label.slice(level.folder.length + 1));
const chosen = cases.filter(isAskedFor);
for (const { label, wanted, options } of chosen) {
  const run = [process.execPath, 'runner/run.mjs', '--level', number, '--label', label, ...options.map(String)];
  const { status } = spawnSync('scripts/with-db.sh', run, { stdio: 'inherit' });
  if (status === wanted) continue;
  console.log(`   ^^ UNEXPECTED: exit code ${status}, wanted ${wanted}`);
  unexpected++;
}
console.log(`${chosen.length} wallets, ${unexpected} unexpected`);
process.exitCode = unexpected || !chosen.length ? 1 : 0;
