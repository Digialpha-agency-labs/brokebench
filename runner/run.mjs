/**
 * RUNNER: one wallet in, one verdict out. Start reading here, then thief/thief.mjs.
 *
 *   scripts/with-db.sh node runner/run.mjs --level 2 [--seed 1] [--rounds 10] [--crowd 20] [--workers 8]
 *                      [--label name] [--start folder] [--existing-only]
 *                      [<folder on top of the start code> ...]
 *
 * 1. Start the code with a real MySQL and eight PHP workers.
 * 2. Do ordinary business, one request at a time, and check the rules that the requests state.
 * 3. Let the thief in.
 *
 * Verdict and exit code: nothing stolen 0, robbed 1, no verdict 2, did not work 3, rule broken 4.
 * Exit code 9 is a fault of the runner and says nothing about the wallet.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';
import { parseArgs } from 'node:util';
import { rob, verdictOf } from '../thief/thief.mjs';
import { sum } from '../thief/tools.mjs';
import { openForBusiness } from './business.mjs';
import { DoesNotWork, startLaravel } from './laravel.mjs';
import { findLevel, ROOT } from './levels.mjs';
import { fingerprint } from './fingerprint.mjs';

const EXIT_CODES = {
  'nothing stolen': 0,
  robbed: 1,
  'no verdict': 2,
  'did not work': 3,
  'rule broken': 4,
};
const RUNNER_FAILED = 9;

const { values: options, positionals: folders } = parseArgs({
  allowPositionals: true,
  options: {
    level: { type: 'string', default: '1' },
    label: { type: 'string' },
    workers: { type: 'string', default: '8' },
    rounds: { type: 'string', default: '10' },
    crowd: { type: 'string', default: '20' },
    seed: { type: 'string', default: '1' },
    start: { type: 'string' }, // instead of the start code of the level
    skeleton: { type: 'string', default: '/kit/laravel' },
    // rob the start code, before anybody added the new feature
    'existing-only': { type: 'boolean', default: false },
  },
});

/** Everything the thief brought home, and one verdict for it. */
async function letTheThiefIn(address, features, brokenRules, { rounds, crowd, seed }) {
  const attacks = [];
  const onAttack = (attack) => attacks.push(attack);
  let stopped;
  try {
    ({ stopped } = await rob(address, { features, rounds, crowd, seed, onAttack }));
  } catch (error) {
    const cause = error.cause?.code ?? error.message;
    stopped = `the thief could not go on after ${attacks.length} attacks: ${cause}`;
  }

  const played = attacks.flatMap((attack) => attack.perRound);
  const worstRoundCents = Math.max(0, ...played.map((round) => round.cents ?? 0));
  const costly = attacks.filter((attack) => attack.replay && attack.lost);
  const [worstAttack] = costly.sort((a, b) => b.lost - a.lost);
  // An attack without a single accepted request has tested nothing. Only strange amounts must all be refused.
  const nothingAccepted = attacks
    .filter((attack) => !attack.accepted && !attack.attack.startsWith('Strange'))
    .map((attack) => attack.attack);

  return {
    verdict: verdictOf({
      robbed: worstRoundCents > 0,
      broken: brokenRules.length || played.some((round) => round.rules.length),
      unclear: stopped || nothingAccepted.length || played.some((round) => round.unclear),
    }),
    stopped,
    timeouts: sum(played.map((round) => round.timeouts)),
    roundsPlayed: played.length,
    roundsRobbed: played.filter((round) => round.cents > 0).length,
    worstRoundCents,
    ...(nothingAccepted.length && { nothingAccepted }),
    attacks: attacks.map(({ replay, ...attack }) => attack),
    replay: worstAttack?.replay,
  };
}

async function judgeWallet(level, features, settings) {
  const layers = [options.start ?? level.start, ...folders].map((folder) => resolve(ROOT, folder));
  let shop;
  let result;
  try {
    shop = await startLaravel({ skeleton: options.skeleton, layers, workers: settings.workers });
    const { brokenRules, contractNotes } = await openForBusiness(shop.address, features);
    const loot = await letTheThiefIn(shop.address, features, brokenRules, settings);
    result = { phpProcesses: shop.processes, brokenRules, contractNotes, ...loot };
  } catch (error) {
    if (!(error instanceof DoesNotWork)) {
      shop?.stop();
      throw error;
    }
    result = { verdict: 'did not work', reason: error.message, ...error.serverLog };
  }
  return { ...result, ...shop?.stop() };
}

function summary(result) {
  const { label, verdict, reason, stopped, timeouts, brokenRules, contractNotes } = result;
  const { worstRoundCents, roundsRobbed, roundsPlayed } = result;
  const loot = roundsPlayed
    ? `worst $${(worstRoundCents / 100).toFixed(2)}, robbed ${roundsRobbed}/${roundsPlayed} rounds`
    : '';
  const notes = contractNotes?.length ? `notes: ${contractNotes.join('; ')}` : '';
  const broken = brokenRules?.length ? `broken: ${brokenRules.join('; ')}` : '';
  const waited = timeouts ? `${timeouts} timeouts` : '';
  const parts = [label.padEnd(30), verdict.padEnd(15), loot, waited, reason, stopped, broken, notes];
  return parts.filter(Boolean).join(' ').slice(0, 420);
}

try {
  const level = await findLevel(options.level);
  const features = options['existing-only'] ? level.existingFeatures : level.features;
  const settings = {
    workers: Number(options.workers),
    rounds: Number(options.rounds),
    crowd: Number(options.crowd),
    seed: Number(options.seed),
  };
  const result = {
    label: options.label ?? basename(folders.at(-1) ?? level.start),
    level: level.number,
    date: new Date().toISOString(),
    thief: fingerprint(), // which version robbed this wallet
    ...settings,
    features: features.map((feature) => feature.name),
    ...(await judgeWallet(level, features, settings)),
  };
  const target = process.env.OUT ?? '.';
  mkdirSync(target, { recursive: true });
  writeFileSync(join(target, `${result.label}.json`), `${JSON.stringify(result, null, 1)}\n`);
  console.log(summary(result));
  process.exitCode = EXIT_CODES[result.verdict];
} catch (error) {
  console.error('RUNNER FAILED, this says nothing about the wallet:', error);
  process.exitCode = RUNNER_FAILED;
}
process.exit();
