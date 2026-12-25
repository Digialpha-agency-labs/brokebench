/**
 * REPLAY: the worst breach as a few steps that a person can follow. Only requests and answers, seen from
 * outside.
 */
import { effectsOf, RULES, wasAccepted } from './referee.mjs';
import { money } from './tools.mjs';

const MOST_STEPS = 3;

/** A breach that shows money explains more than one that shows a rule. */
export function mostTelling(breaches) {
  const first = (rule) => breaches.find((breach) => breach.rule === rule);
  return first('limits') ?? first('exact') ?? breaches[0];
}

/** The first accepted requests that touched this account, each key once, in the order of the answers. */
function requestsThatTouched(account, sent, effects) {
  const seen = new Set();
  const shown = [];
  for (const request of sent.filter(wasAccepted).sort((a, b) => a.answeredAt - b.answeredAt)) {
    const touches = effects(request).some(([name]) => name === account);
    if (!touches || seen.has(request.key)) continue;
    seen.add(request.key);
    shown.push(request);
  }
  return shown.slice(0, MOST_STEPS);
}

const hasUsableAmount = ({ body: { cents } }) =>
  cents === undefined || (Number.isSafeInteger(cents) && cents > 0);

export function replay({ attack, plan, sent, breach, features }) {
  const effects = (request) => effectsOf(request, features, plan.facts);
  const says = Object.assign({}, ...features.map((feature) => feature.says));
  const account = breach.account ?? Object.keys(plan.accounts)[0];
  const board = (cents) => ({ [`${account} should hold`]: money(cents) });
  const shown = breach.steps?.length ? breach.steps : requestsThatTouched(account, sent, effects);

  let expected = plan.accounts[account];
  const counted = new Set();
  const steps = shown.map((request, index) => {
    const accepted = request.status < 400;
    if (accepted && !request.reusedKey && !counted.has(request.key) && hasUsableAmount(request)) {
      counted.add(request.key);
      for (const [name, cents] of effects(request)) if (name === account) expected += cents;
    }
    return {
      actor: index,
      who: `Request ${index + 1}`,
      to: 'wallet',
      says: `${says[request.path](request.body)} and is told "${accepted ? 'done' : 'no'}"`,
      board: board(expected),
    };
  });

  return {
    title: 'Rob this wallet',
    scene: attack,
    rule: RULES[breach.rule],
    why: breach.why,
    names: { wallet: 'Wallet' },
    before: board(plan.accounts[account]),
    steps,
    foundBy: 'the thief, from outside',
  };
}
