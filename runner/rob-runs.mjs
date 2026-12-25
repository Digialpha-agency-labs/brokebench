/**
 * ROB RUNS: robs wallets that models wrote, each with three seeds. Inside the box:
 *
 *   node runner/rob-runs.mjs results/full full-opus-l2-01 full-sonnet-l2-01
 *
 * A planted bug of the same level is robbed in the same session. If that one comes out clean, the session does not count.
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { findLevel } from './levels.mjs';

const SEEDS = [1, 2, 3];

function run(label, options) {
  const command = [process.execPath, 'runner/run.mjs', '--label', label, ...options];
  spawnSync('scripts/with-db.sh', command, { stdio: 'inherit' });
}

/** A saved wallet holds only what the model changed. Its start code may be saved next to the runs. */
async function startOf(level) {
  const { start } = await findLevel(level);
  const saved = join(folder, 'start', start);
  return existsSync(saved) ? saved : start;
}

const [folder, ...ids] = process.argv.slice(2);
const levelOf = (id) => JSON.parse(readFileSync(join(folder, id, 'run.json'), 'utf8')).level;

for (const id of ids) {
  const level = levelOf(id);
  const start = await startOf(level);
  for (const seed of SEEDS) {
    const wallet = ['--start', start, join(folder, id, 'wallet')];
    run(`${id}-seed${seed}`, ['--level', String(level), '--seed', String(seed), ...wallet]);
  }
}

const { number, correct, planted, control } = await findLevel(levelOf(ids[0]));
const { path } = planted.find(({ name }) => name === control);
run(`zz-control-${ids[0]}`, ['--level', String(number), correct, path]);
