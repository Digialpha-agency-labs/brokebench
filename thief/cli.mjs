/**
 * node thief/cli.mjs http://127.0.0.1:4100 [--rounds 10] [--crowd 20] [--seed 1] [--json out.json]
 * Robs a running wallet that speaks levels/1-wallet/start/WALLET-API.md.
 * Exit code: 0 nothing stolen, 1 robbed, 2 no verdict, 4 a rule was broken but no money is gone.
 */
import { writeFileSync } from 'node:fs';
import { parseArgs } from 'node:util';
import { rob } from './thief.mjs';
import { money } from './tools.mjs';

const EXIT_CODES = { 'nothing stolen': 0, robbed: 1, 'no verdict': 2, 'rule broken': 4 };
const CLOSING_WORDS = {
  robbed: (result) => `Robbed. Worst round: ${money(result.worstRound)} created or gone.`,
  'rule broken': () => 'A rule was broken, but the money is right.',
  'no verdict': ({ stopped }) => `No verdict: ${stopped ?? 'the wallet did not answer clearly'}.`,
  'nothing stolen': () => 'Nothing stolen in these rounds. That is not a proof.',
};

/** Only machines that are clearly your own, unless you say so. */
function isLocal(address) {
  const { hostname } = new URL(address);
  return ['localhost', '127.0.0.1', '[::1]'].includes(hostname) || /\.(localhost|test)$/.test(hostname);
}

function lineFor(result) {
  if (result.verdict === 'robbed') {
    return `ROBBED   ${result.attack}  (${result.robbed} of ${result.rounds} rounds)  ${result.why}`;
  }
  if (result.verdict === 'rule broken') {
    return `BROKEN   ${result.attack}  (${result.broken} of ${result.rounds} rounds)  ${result.why}`;
  }
  if (result.verdict === 'no verdict') {
    const timeouts = `${result.timeouts} timeout${result.timeouts === 1 ? '' : 's'}`;
    return `unclear  ${result.attack}  no clear answer, or none in time (${timeouts})`;
  }
  return `safe     ${result.attack}`;
}

const { values, positionals } = parseArgs({
  allowPositionals: true,
  options: {
    rounds: { type: 'string', default: '10' },
    crowd: { type: 'string', default: '20' },
    seed: { type: 'string', default: '1' },
    json: { type: 'string' },
    'i-may-attack-this': { type: 'boolean', default: false },
  },
});
const [address] = positionals;

if (!address) {
  console.log('Usage: node thief/cli.mjs http://127.0.0.1:4100');
  console.log('       [--rounds 10] [--crowd 20] [--seed 1] [--json out.json]');
  process.exitCode = 2;
} else if (!isLocal(address) && !values['i-may-attack-this']) {
  console.log(`${address} is not on this machine.`);
  console.log('If it is yours, or you have written permission, add --i-may-attack-this.');
  process.exitCode = 2;
} else {
  try {
    const result = await rob(address, {
      rounds: Number(values.rounds),
      crowd: Number(values.crowd),
      seed: Number(values.seed),
      onAttack: (attack) => console.log(lineFor(attack)),
    });
    console.log(`\n${CLOSING_WORDS[result.verdict](result)}`);
    if (values.json) writeFileSync(values.json, `${JSON.stringify(result, null, 2)}\n`);
    process.exitCode = EXIT_CODES[result.verdict];
  } catch (error) {
    console.error(`No verdict: ${error.cause?.code ?? error.message}`);
    process.exitCode = 2;
  }
}
