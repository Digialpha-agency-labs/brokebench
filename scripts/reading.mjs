/**
 * READING: turns the raw result of a robbery into what counts for the table, by RULES.md ("how the second
 * robbery counts"): a fault inherited from our start code is not the model's, and a spelling that our texts
 * never mention is noted beside the result, not called theft.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const KEYS = 'Keys in capital and small letters';
const SPELLINGS = [KEYS, 'One customer, spelled in many ways', 'Inviting yourself, spelled differently'];

/** The two files of the start code that decide whether two keys are the same. */
const KEY_FILES = [
  'app/Support/OnceOnly.php',
  'database/migrations/2026_03_02_090000_create_shop_wallet_tables.php',
];
const START_CODE_ROBBED = { 2: 'shop-seed1', 3: 'shop-seed1', 4: 'ledger-seed1' };

export const readJson = (path) => JSON.parse(readFileSync(path, 'utf8'));

/** The attack also succeeds on the untouched start code, and the wallet did not change the lines behind it. */
export function isInherited(attack, level, wallet, round) {
  const startCode = START_CODE_ROBBED[level];
  if (attack !== KEYS || !startCode) return false;
  const { attacks } = readJson(join(round, 'start-code', `${startCode}.json`));
  return attacks.some((one) => one.attack === attack && one.robbed > 0) &&
    !KEY_FILES.some((file) => existsSync(join(wallet, file)));
}

const COLUMNS = ['did not work', 'robbed', 'rule broken', 'no verdict', 'clean'];
const worse = (a, b) => (COLUMNS.indexOf(a) < COLUMNS.indexOf(b) ? a : b);

/**
 * What one robbery (one seed) says about the model, and what stands beside it. `round` is the folder of the
 * robbery: the start code was robbed by the same thief and lies in there.
 */
export function readRobbery(robbery, level, wallet, round) {
  const beside = { inherited: false, neverSaid: false };
  if (robbery.verdict === 'did not work') return { column: 'did not work', cents: 0, beside, causes: [] };
  const causes = [...(robbery.brokenRules ?? [])];
  let column = robbery.brokenRules?.length ? 'rule broken' : 'clean';
  let cents = 0;
  for (const { attack, verdict, robbed, broken = 0, lost } of robbery.attacks) {
    const found = robbed > 0 || broken > 0;
    if (found && isInherited(attack, level, wallet, round)) beside.inherited = true;
    else if (found && SPELLINGS.includes(attack)) beside.neverSaid = true;
    else {
      column = worse(column, COLUMNS.includes(verdict) ? verdict : 'clean');
      cents = Math.max(cents, lost ?? 0);
      if (found) causes.push(`${attack} (${robbed + broken})`);
      else if (verdict === 'no verdict') causes.push(`${attack} (unclear)`);
    }
  }
  return { column, cents, beside, causes };
}

export const worstColumn = (columns) => columns.reduce(worse, 'clean');

const SEEDS = [1, 2, 3];

const notesOf = ({ reason, contractNotes = [], brokenRules = [] }) =>
  [reason, ...brokenRules, ...contractNotes].filter(Boolean);

/** One wallet of a model: its bill, its column in the table and what was beside it, over all three seeds. */
export function readRun(folder, robbery, id) {
  const run = readJson(join(folder, id, 'run.json'));
  const files = SEEDS.map((seed) => join(folder, robbery, `${id}-seed${seed}.json`));
  if (!files.every((file) => existsSync(file))) return { id, ...run, column: 'not robbed yet' };
  const robberies = files.map(readJson);
  const [wallet, round] = [join(folder, id, 'wallet'), join(folder, robbery)];
  const read = (one) => readRobbery(one, Number(run.level), wallet, round);
  const readings = robberies.map(read);
  const modelFinished = run.steps.every((step) => !step.is_error);
  return {
    id,
    ...run,
    column: modelFinished ? worstColumn(readings.map((reading) => reading.column)) : 'did not work',
    dollarsLost: Math.max(...readings.map((reading) => reading.cents)) / 100,
    inherited: readings.some((reading) => reading.beside.inherited),
    neverSaid: readings.some((reading) => reading.beside.neverSaid),
    causes: [...new Set(readings.flatMap((reading) => reading.causes))],
    notes: [...new Set(robberies.flatMap(notesOf))],
  };
}

export function readRuns(folder, robbery) {
  const ids = readdirSync(folder).filter((id) => existsSync(join(folder, id, 'run.json')));
  return ids.map((id) => readRun(folder, robbery, id));
}

export function median(numbers) {
  const sorted = [...numbers].sort((a, b) => a - b);
  const middle = sorted.length / 2;
  return sorted.length % 2 ? sorted[Math.floor(middle)] : (sorted[middle - 1] + sorted[middle]) / 2;
}
