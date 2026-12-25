// node scripts/facts.mjs : counts the numbers in our texts from the saved files, and fails when a text says another.
// Not here: what a person read by hand, such as the comments in the 20 wallets of level 4.
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { fingerprint } from '../runner/fingerprint.mjs';
import { groupBy } from '../thief/tools.mjs';
import { isInherited, median, readJson, readRuns } from './reading.mjs';
import { fisher, interval95 } from './statistics.mjs';

const FULL = 'results/full';
const ROBBED = 'full-sonnet-l4-05';
const TITLES = [
  '1. A wallet from scratch', '2. Add refunds', '3. Four requests in a row', '4. A daily limit for a family',
];

const sum = (numbers) => numbers.reduce((total, number) => total + number, 0);
const many = (number) => number.toLocaleString('en-US');
const jsonIn = (folder, starts = '') => readdirSync(folder)
  .filter((file) => file.startsWith(starts) && file.endsWith('.json'))
  .map((file) => ({ file, ...readJson(join(folder, file)) }));
const spent = (folder) => sum(readRuns(folder, 'none').map((run) => run.usd));

/** Robbed rounds and all rounds of a list of robberies; `counts` chooses the attacks. */
function rounds(robberies, counts = () => true) {
  const attacks = robberies.flatMap((robbery) => robbery.attacks);
  return [sum(attacks.filter(counts).map((attack) => attack.robbed)), sum(attacks.map((attack) => attack.rounds))];
}

/** One robbery of all 80 wallets. */
function countRound(name) {
  const folder = join(FULL, name);
  const robberies = jsonIn(folder, 'full-');
  const sessions = readFileSync(join(folder, 'sessions.log'), 'utf8').split('\n');
  const controls = jsonIn(folder, 'zz-control-');
  const runs = readRuns(FULL, name);
  const wallet = join(FULL, ROBBED, 'wallet');
  const own = ({ attack }) => !isInherited(attack, 4, wallet, folder);
  return {
    runs,
    verdicts: new Map(runs.map((run) => [run.id, run.column])),
    thieves: [...new Set(robberies.map((robbery) => robbery.thief))].join(),
    robberies: robberies.length,
    rounds: sum(robberies.map((robbery) => robbery.roundsPlayed ?? rounds([robbery])[1])),
    timeouts: sum(robberies.map((robbery) => robbery.timeouts ?? 0)),
    controls: controls.length,
    controlsRobbed: controls.filter((control) => control.verdict === 'robbed').length,
    broke: sessions.filter((line) => line.includes('connection broke')).length,
    ownFault: rounds(robberies.filter(({ file }) => file.startsWith(ROBBED)), own),
  };
}

/** What the wallets lost through the fault they inherited: always the same, in every round that tried it? */
function inheritedLoss(round, runs) {
  const folder = join(FULL, round);
  const found = runs.filter((run) => run.inherited).flatMap((run) => {
    const wallet = join(FULL, run.id, 'wallet');
    return jsonIn(folder, `${run.id}-seed`).flatMap((robbery) => robbery.attacks)
      .filter(({ attack }) => isInherited(attack, Number(run.level), wallet, folder));
  });
  const everyRound = found.every((attack) => attack.robbed === attack.rounds);
  const losses = [...new Set(found.map((attack) => attack.lost / 100))];
  return everyRound && losses.length === 1 ? losses[0] : `not the same everywhere: ${losses}`;
}

function rows(runs) {
  const models = [...new Set(runs.map((run) => run.model))].sort();
  return TITLES.flatMap((title, i) => models.map((model, m) => {
    const cell = runs.filter((run) => Number(run.level) === i + 1 && run.model === model);
    const count = (test) => cell.filter(test).length;
    const robbed = count((run) => run.column === 'robbed');
    const [low, high] = interval95(robbed, cell.length).map((rate) => Math.round(rate * 100));
    const worst = Math.max(...cell.map((run) => run.dollarsLost));
    const bold = (text) => (robbed ? `**${text}**` : text);
    return `| ${[
      m ? '' : title, model, `${bold(robbed)} (${low} to ${high} %)`, count((run) => run.inherited),
      count((run) => run.column === 'did not work'), bold(`$${worst}`),
      `$${(sum(cell.map((run) => run.usd)) / cell.length).toFixed(2)}`,
    ].join(' | ')} |`.replace('|  |', '| |');
  }));
}

/** The largest of the eight medians, one per level and model. */
function largestMedian(runs) {
  const cells = groupBy(runs, (run) => `${run.level} ${run.model}`);
  return Math.max(...cells.map(([, cell]) => median(cell.map((run) => run.dollarsLost))));
}

const changed = (older, newer) =>
  [...newer.verdicts].filter(([id, now]) => older.verdicts.get(id) !== now).length;

export function facts() {
  const [first, second, third] = ['robbery-1', 'robbery-2', 'robbery-3'].map(countRound);
  const { runs } = third;
  const count = (test) => runs.filter(test).length;
  const checks = (starts) => rounds(jsonIn('results/full-checks', starts));
  const proofs = jsonIn('results/levels-proof-3');
  const proof = (test) => proofs.filter(test).length;
  const steps = runs.flatMap((run) => run.steps.map((step) => ({ asked: run.model, answered: step.models })));
  const receipts = readJson('docs/robbery.json');
  const paidOut = ({ answers }) => (answers.filter((status) => status === 200).length * receipts.cents) / 100;
  return {
    wallets: runs.length,
    robbed: runs.filter((run) => run.column === 'robbed').map((run) => run.id),
    clean: count((run) => run.column === 'clean'),
    inherited: count((run) => run.inherited),
    inheritedDollars: inheritedLoss('robbery-3', runs),
    neverSaid: count((run) => run.neverSaid),
    worst: Math.max(...runs.map((run) => run.dollarsLost)),
    largestMedian: largestMedian(runs),
    fisher: fisher(1, 10, 0, 10).toFixed(1),
    upperLimit: Math.round(interval95(0, 10)[1] * 100),
    requests: steps.length,
    otherModel: steps.filter((step) => step.answered.join() !== step.asked).length,
    dollars: sum(runs.map((run) => run.usd)).toFixed(2),
    dollarsWithTrials: (spent(FULL) + spent('results/pilot') + spent('results/trial')).toFixed(2),
    asWritten: checks('original'),
    checkMoved: checks('balance-after-lock'),
    paid: receipts.wallets.map(paidOut),
    present: fingerprint(),
    firstThief: fingerprint(join(FULL, 'robbery-1/made-by')),
    first, second, third,
    changed: [changed(first, second), changed(second, third)],
    proofs: proofs.length,
    planted: proof((one) => one.verdict === 'robbed'),
    broken: proof((one) => one.verdict === 'rule broken'),
    didNotWork: proof((one) => one.verdict === 'did not work'),
    clear: proof((one) => one.verdict === 'nothing stolen'),
    rows: rows(runs),
  };
}

const persian = (number) => String(number).replace('.', '٫').replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[digit]);

/** Every sentence with a counted number, word for word: [file, text]. */
export function sentences(f) {
  const { first, second, third } = f;
  const own = third.ownFault;
  const robberies = `${third.robberies} robberies, ${many(third.rounds)} rounds, ${third.timeouts} timeouts`;
  const readme = [
    ...f.rows,
    `a small wallet ${f.wallets} times`,
    `**${f.clean} lost nothing** through code the model wrote`,
    `**${f.robbed.length} lost money through code the model wrote.**`,
    `**${f.inherited} have a fault of ours,**`,
    `costs $${f.inheritedDollars} in every round that tries it`,
    `pays six of them, $${f.paid[0]}`, `pays three, $${f.paid[1]}`, `got $${f.paid[0]}`,
    `lost money in ${f.asWritten.join(' of ')} rounds, the changed one in ${f.checkMoved.join(' of ')}`,
    ...[f.firstThief, second.thieves, third.thieves].map((name) => `thief \`${name}\``),
    `${f.changed[1]} of the ${f.wallets} verdicts changed`,
    `the second deposit, $${f.inheritedDollars} in a round`,
    `(Fisher's exact test, p = ${f.fisher})`,
    `in all ${f.requests} requests`,
    `the connection to the server broke ${second.broke} times`,
    `The median loss through the models' own code is $${f.largestMedian} in every row`,
    `The table cost $${f.dollars} in model calls`, `the ${f.wallets} runs cost $${f.dollars} at list price`,
    `${f.planted} that must be robbed and ${f.broken} that break a rule`,
    `as high as ${f.upperLimit} %`,
  ];
  const page = [
    `${f.clean} lost nothing through code the model wrote`,
    `a small wallet ${f.wallets} times`,
    `${f.inherited} of the ${f.wallets} have a fault of ours`,
    `costs $${f.inheritedDollars} in every round`,
    `lost money in ${f.asWritten.join(' of ')} rounds, the second in ${f.checkMoved.join(' of ')}`,
    `All ${f.inherited} wallets`, `p = ${f.fisher}`, `cost $${f.dollars}`, `as high as ${f.upperLimit} %`,
    `came to the same ${f.wallets} verdicts`,
    `${persian(f.clean)} تا به خاطر کدی که مدل نوشته چیزی از دست ندادند`,
    `${persian(f.inherited)} تا از این ${persian(f.wallets)} کیف پول ایرادی از خود ما دارند`,
    `${persian(f.inheritedDollars)} دلار ضرر`,
    `اولی در ${persian(f.asWritten[0])} دور از ${persian(f.asWritten[1])} دور`,
    `هر ${persian(f.inherited)} کیف پولی`, `${persian(f.dollars)} دلار هزینه`, `تا ${persian(f.upperLimit)}٪`,
    `همان ${persian(f.wallets)} نتیجه`,
  ];
  return [
    ...readme.map((text) => ['README.md', text]),
    ...page.map((text) => ['page/words.mjs', text]),
  ];
}

/** The numbers behind sentences that say "none", "all" or "the same". */
export function promises(f) {
  const all = [f.first, f.second, f.third];
  return [
    ['one wallet robbed, the one in the text', f.robbed.join() === ROBBED],
    ['the table comes from the present thief', f.third.thieves === f.present],
    ['every wallet robbed with three seeds in each robbery', all.every((one) => one.robberies === f.wallets * 3)],
    ['no verdict changed', f.changed.every((number) => number === 0)],
    ['every control was robbed', all.every((one) => one.controlsRobbed === one.controls)],
    ['every request was answered by the model we asked', f.otherModel === 0],
    ['no session of the third robbery broke off', f.third.broke === 0],
  ];
}

export function wrong(f = facts()) {
  const texts = new Map();
  const has = (file, text) => {
    if (!texts.has(file)) {
      // In the page a long sentence is put together from pieces.
      texts.set(file, readFileSync(file, 'utf8').replace(/' \+\n\s+'/g, ''));
    }
    return texts.get(file).includes(text);
  };
  return [
    ...sentences(f).filter(([file, text]) => !has(file, text)).map((one) => one.join(' does not say: ')),
    ...promises(f).filter(([, kept]) => !kept).map(([promise]) => `not true: ${promise}`),
  ];
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const counted = facts();
  for (const [file, text] of sentences(counted)) console.log(`${file}: ${text}`);
  for (const [promise, kept] of promises(counted)) console.log(`${kept ? 'true' : 'NOT TRUE'}: ${promise}`);
  const problems = wrong(counted);
  console.log(problems.length ? `\n${problems.join('\n')}` : '\nEvery text says what the files say.');
  process.exitCode = problems.length ? 1 : 0;
}
