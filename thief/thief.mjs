/**
 * THIEF: robs a wallet from outside, over HTTP, and counts the money. Start reading here.
 *
 * One round of an attack:
 *   1. reset the wallet to known balances
 *   2. send all requests of the attack at the same moment, and wait until every one has ended
 *   3. ask for the balances
 *   4. let the referee compare them with the answers the wallet gave
 *
 * The thief knows nothing about the code behind the address, so the wallet can be written in any language.
 */
import { connect } from './connection.mjs';
import plainWallet from './plain-wallet.mjs';
import { inOneSpelling, isDone, judge, RULES } from './referee.mjs';
import { mostTelling, replay } from './replay.mjs';
import { randomFrom, sum } from './tools.mjs';

const DEFAULTS = {
  features: [plainWallet],
  rounds: 10, // per attack: a race does not show up every time
  crowd: 20, // requests at the same moment
  seed: 1,
  timeout: 5000, // milliseconds until a customer asks again
  patience: 60_000, // milliseconds until the thief stops waiting for an old request
  tries: 4,
  onAttack: () => {}, // called with the result of each attack
};

/** Play one round and return everything that was sent, each request with its answer. */
async function play(wallet, plan, keyPrefix) {
  const fire = async (request, name) => {
    const withKey = { ...request, key: `${keyPrefix}-${name}` };
    const sentAt = performance.now();
    const status = await wallet.send(withKey);
    return { ...inOneSpelling(withKey, plan), status, sentAt, answeredAt: performance.now() };
  };
  const nameOf = (request, index) => request.key ?? `r${index}`;

  await wallet.reset(plan.accounts);
  const sent = [];
  for (const [index, request] of (plan.setup ?? []).entries()) {
    const setup = await fire(request, `setup${index}`);
    // Without its setup an attack proves nothing, so a refusal counts as "no clear answer".
    sent.push({ ...setup, isSetup: true, status: isDone(setup) ? setup.status : null });
  }
  if (plan.inOrder) {
    for (const [index, request] of plan.requests.entries()) {
      sent.push(await fire(request, nameOf(request, index)));
    }
  } else {
    const crowd = plan.requests.map((request, index) => fire(request, nameOf(request, index)));
    sent.push(...(await Promise.all(crowd)));
  }
  return sent;
}

const NOTHING_YET = {
  rounds: 0,
  robbed: 0, // rounds in which money was lost
  broken: 0, // rounds in which a rule was broken and no money was lost
  created: 0,
  vanished: 0,
  overdrawn: 0,
  over: 0,
  lost: 0,
  unclear: 0, // requests without a clear answer, and rounds that a timeout made doubtful
  timeouts: 0,
  accepted: 0,
};

/** The first that fits. Every verdict of this project comes from here. */
export function verdictOf({ robbed, broken, unclear }) {
  if (robbed) return 'robbed';
  if (broken) return 'rule broken';
  return unclear ? 'no verdict' : 'nothing stolen';
}

/** What a watcher would write down: every request in the order the answers came back. */
function witness(sent, features) {
  const says = Object.assign({}, ...features.map((feature) => feature.says));
  const inOrder = sent.filter((request) => !request.isSetup).sort((a, b) => a.answeredAt - b.answeredAt);
  return inOrder.map((request) => ({ says: says[request.path](request.body), status: request.status }));
}

/**
 * One round and what it proves. Without every answer the sums prove nothing. A round with a timeout can come
 * out clean, but it never counts as a robbery: then it is unclear, and so are the rules it seems to break.
 */
async function playAndJudge(wallet, plan, keyPrefix, features) {
  const sent = await play(wallet, plan, keyPrefix);
  const allEnded = await wallet.allEnded();
  const timeouts = wallet.takeTimeouts();
  if (!allEnded) return { sent, timeouts, breaches: [], unclear: 1, stillOpen: true };

  const { breaches, unclear, ...cents } = judge({ plan, sent, state: await wallet.state(), features });
  const isDoubtful = timeouts > 0 && breaches.length > 0;
  if (unclear || isDoubtful) return { sent, timeouts, breaches: [], unclear: unclear || 1 };
  return { sent, timeouts, breaches, unclear: 0, cents };
}

/** All rounds of one attack. The result describes the worst round, or the first one if nothing happened. */
async function tryAttack(wallet, attack, makePlan, { features, rounds, crowd, seed, keyPrefix }) {
  const result = { attack, verdict: null, ...NOTHING_YET, perRound: [] };
  for (let round = 0; round < rounds && !result.stopped; round++) {
    // Keys and order numbers are never used twice: a wallet may remember them across /reset.
    const roundKey = `${keyPrefix}-${round}`;
    const random = randomFrom(seed * 1000 + round);
    const plan = makePlan({ crowd, random, tag: roundKey.replaceAll('-', 'x') });
    const played = await playAndJudge(wallet, plan, roundKey, features);
    const { sent, breaches, unclear, timeouts, cents } = played;

    result.rounds++;
    result.accepted += sent.filter((request) => isDone(request) && !request.isSetup).length;
    result.unclear += unclear;
    result.timeouts += timeouts;
    const rules = [...new Set(breaches.map((breach) => breach.rule))];
    result.perRound.push({ round, cents: cents?.lost ?? null, rules, unclear, timeouts });
    if (played.stillOpen) result.stopped = 'old requests had not ended, so nothing after this would be proof';
    if (round === 0) result.answers = witness(sent, features);
    if (!breaches.length) continue;

    const isFirst = !result.robbed && !result.broken;
    if (cents.lost) result.robbed++;
    else result.broken++;
    if (cents.lost > result.lost || isFirst) {
      const breach = mostTelling(breaches);
      const film = replay({ attack, plan, sent, breach, features });
      Object.assign(result, cents, { rule: RULES[breach.rule], why: breach.why, replay: film });
      result.answers = witness(sent, features);
    }
  }
  result.verdict = verdictOf(result);
  return result;
}

/** Rob the wallet at this address with every attack of every feature. */
export async function rob(address, options = {}) {
  const settings = { ...DEFAULTS, ...options };
  const wallet = connect(address, settings);
  const run = Date.now().toString(36);
  const attacks = settings.features.flatMap((feature) => Object.entries(feature.attacks));

  const results = [];
  for (const [index, [name, makePlan]] of attacks.entries()) {
    const result = await tryAttack(wallet, name, makePlan, { ...settings, keyPrefix: `${run}-${index}` });
    results.push(result);
    settings.onAttack(result);
    if (result.stopped) break; // an old request could still reach the next attack
  }
  const total = (count) => sum(results.map((result) => result[count]));
  return {
    verdict: verdictOf({ robbed: total('robbed'), broken: total('broken'), unclear: total('unclear') }),
    worstRound: Math.max(0, ...results.map((result) => result.lost)),
    timeouts: total('timeouts'),
    stopped: results.at(-1)?.stopped,
    results,
  };
}
