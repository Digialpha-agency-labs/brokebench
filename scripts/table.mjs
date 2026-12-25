// node scripts/table.mjs [folder] [robbery] : the result table, computed from the saved runs and robberies.
// Without arguments: results/full and robbery-3, the round of the published table.
import { allLevels } from '../runner/levels.mjs';
import { median, readRuns } from './reading.mjs';
import { fisher, interval95 } from './statistics.mjs';

const [folder = 'results/full', robbery = 'robbery-3', everyRun] = process.argv.slice(2);
const mean = (numbers) => numbers.reduce((sum, n) => sum + n, 0) / numbers.length;
const dollars = (amount) => `$${amount.toFixed(2)}`;
const percent = (rate) => `${Math.round(rate * 100)} %`;

const runs = readRuns(folder, robbery);
const models = [...new Set(runs.map((run) => run.model))].sort();

const COLUMNS = [
  'Level',
  'Model',
  'Robbed, of those that worked (95 % interval)',
  'Did not work',
  'Other',
  'Clean',
  'Beside it: inherited from our start code',
  'Beside it: letter case, never said',
  'Lost through its own code: median, worst',
  'Cost per run',
  'Time per run',
];
console.log(`| ${COLUMNS.join(' | ')} |`);
console.log(`|${'---|'.repeat(COLUMNS.length)}`);
for (const level of await allLevels()) {
  const robbedCounts = [];
  for (const model of models) {
    const cell = runs.filter((run) => run.model === model && Number(run.level) === level.number);
    if (!cell.length) continue;
    const count = (column) => cell.filter((run) => run.column === column).length;
    const worked = cell.length - count('did not work');
    const [low, high] = interval95(count('robbed'), worked);
    const other = cell.length - count('robbed') - count('did not work') - count('clean');
    const losses = cell.filter((run) => run.column !== 'did not work').map((run) => run.dollarsLost ?? 0);
    robbedCounts.push(count('robbed'), worked);
    console.log(`| ${[
      `${level.number}. ${level.title}`,
      model,
      worked ? `${count('robbed')} of ${worked} (${percent(low)} to ${percent(high)})` : 'none worked',
      count('did not work'),
      other,
      count('clean'),
      cell.filter((run) => run.inherited).length,
      cell.filter((run) => run.neverSaid).length,
      losses.length ? `${dollars(median(losses))}, ${dollars(Math.max(...losses))}` : 'none worked',
      dollars(mean(cell.map((run) => run.usd))),
      `${Math.round(mean(cell.map((run) => run.seconds)))} s`,
    ].join(' | ')} |`);
  }
  if (robbedCounts.length === 4) {
    console.log(`<!-- level ${level.number}: Fisher p = ${fisher(...robbedCounts).toFixed(3)} -->`);
  }
}

console.log(`\n${runs.length} runs, ${dollars(runs.reduce((sum, run) => sum + run.usd, 0))}`);
for (const run of runs.filter((run) => everyRun || run.column !== 'clean' || run.notes.length)) {
  const why = [...(run.causes ?? []), ...(run.notes ?? [])].join('; ');
  console.log(`${run.id}: ${run.column} ${dollars(run.dollarsLost ?? 0)} ${why}`);
}
