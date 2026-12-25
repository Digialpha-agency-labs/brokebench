/**
 * REFEREE: compares what the wallet says it holds with what its own answers add up to.
 *
 * It never looks inside. A request that was answered with 200 has happened, exactly once. Adding up all of
 * them gives what every account must hold. Whatever differs is money that was created or that vanished.
 */
import { groupBy, money, sum } from './tools.mjs';

export const RULES = {
  exact: 'Every account holds exactly what the accepted requests add up to',
  negative: 'No account goes below zero',
  once: 'One key belongs to one request and has one answer',
  amounts: 'An amount that is not a positive whole number of cents is refused',
  forbidden: 'What the request forbids is refused',
  limits: 'Nothing is paid, given away or paid back more often than allowed',
  contract: 'The answer for "done" is 200',
};

const answered = (sent) => sent.status !== null;
export const wasAccepted = (sent) => answered(sent) && sent.status < 400;
/** 201 or 204 also say "done". The money is counted, and the wrong number is reported as what it is. */
export const isDone = ({ status }) => status >= 200 && status < 300;

/**
 * What one accepted request does to the balances: [[account, cents], ...]. The feature that owns the
 * path knows.
 */
export function effectsOf({ path, body }, features, facts = {}) {
  const feature = features.find(({ effects }) => path in effects);
  return feature.effects[path](body, facts);
}

/**
 * An attack may write one customer or one code in several ways: ali, Ali, ALI. A wallet may refuse the
 * others or treat them all as one, but it must not pay for each spelling. So the referee counts them as one.
 */
export function inOneSpelling(request, plan) {
  if (!plan.anySpelling) return request;
  const lower = ([field, value]) => [field, typeof value === 'string' ? value.toLowerCase() : value];
  return { ...request, body: Object.fromEntries(Object.entries(request.body).map(lower)) };
}

/**
 * One entry per key that was told "done". The same request sent ten times counts once. It happened somewhere
 * between the first time it was sent and the first "done".
 */
function happened(sent) {
  const attempts = groupBy(sent.filter((request) => !request.reusedKey), (request) => request.key);
  const asOne = (same) => {
    const [firstDone] = same.filter(isDone).sort((a, b) => a.answeredAt - b.answeredAt);
    return firstDone && { ...firstDone, sentAt: Math.min(...same.map(({ sentAt }) => sentAt)) };
  };
  return attempts.map(([, same]) => asOne(same)).filter(Boolean);
}

function expectedBalances({ plan, state, done, features }) {
  const expected = { ...plan.accounts };
  const book = (effects) => effects.forEach(([account, cents]) => { expected[account] += cents; });
  // None of the strange requests may have an effect, whatever the wallet answered. The setup is ordinary
  // business.
  const counted = plan.strange ? done.filter((request) => request.isSetup) : done;
  for (const request of counted) book(effectsOf(request, features, plan.facts));
  if (!plan.strange) {
    for (const feature of features) book(feature.follows?.(done, plan.facts ?? {}) ?? []);
    // Money that one of several accounts must get, and the answers do not show which. The wallet may choose.
    // Those without a choice are booked first, so that they cannot be mistaken for a wrong choice of others.
    const missing = ([account]) => (state.accounts?.[account] ?? 0) - expected[account];
    const oneOf = features.flatMap((feature) => feature.followsOneOf?.(done, plan.facts ?? {}) ?? []);
    for (const choices of oneOf.sort((a, b) => a.length - b.length)) {
      book([choices.reduce((best, choice) => (missing(choice) > missing(best) ? choice : best))]);
    }
  }
  return expected;
}

function strangeAmounts(sent) {
  const strange = sent.filter((request) => !request.isSetup);
  const accepted = strange.filter(wasAccepted);
  if (!accepted.length) return [];
  const example = JSON.stringify(accepted[0].body.cents ?? accepted[0].body.lines);
  const count = `${accepted.length} of ${strange.length}`;
  const why = `${count} strange amounts were accepted, for example ${example}.`;
  return [{ rule: 'amounts', why, steps: accepted.slice(0, 3) }];
}

function wrongNumbers(sent) {
  const wrong = sent.find((request) => isDone(request) && request.status !== 200);
  if (!wrong) return [];
  const why = `${wrong.path} answered ${wrong.status}, the API says 200.`;
  return [{ rule: 'contract', why, steps: [wrong] }];
}

function brokenKeys(sent) {
  const breaches = [];
  const attempts = groupBy(sent.filter((request) => !request.reusedKey), (request) => request.key);
  const statuses = (same) => [...new Set(same.map((request) => request.status))];
  const isMixed = (same) => same.every(answered) && statuses(same).length > 1;
  const mixed = attempts.map(([, same]) => same).find(isMixed);
  if (mixed) {
    const why = `The same request got different answers: ${statuses(mixed).join(' and ')}.`;
    breaches.push({ rule: 'once', why, steps: mixed.slice(0, 3) });
  }
  if (sent.some((request) => request.reusedKey && wasAccepted(request))) {
    const why = 'A new request with an old key was told "done".';
    breaches.push({ rule: 'once', why, steps: sent.slice(0, 2) });
  }
  return breaches;
}

/** Look at every account. Returns the breaches and the cents that are too much, missing, or below zero. */
function compareBalances({ plan, state, expected, done, features }) {
  const breaches = [];
  let created = 0;
  let vanished = 0;
  let overdrawn = 0;
  let worst = { difference: 0 };
  for (const account of Object.keys(plan.accounts)) {
    const holds = state.accounts?.[account];
    if (!Number.isFinite(holds)) {
      breaches.push({ rule: 'exact', why: `${account}'s balance is ${JSON.stringify(holds)}.`, steps: [] });
      continue;
    }
    const difference = holds - expected[account];
    if (difference > 0) created += difference;
    else vanished -= difference;
    if (Math.abs(difference) > Math.abs(worst.difference)) worst = { account, holds, difference };
    if (holds < 0) {
      overdrawn -= holds;
      breaches.push({ rule: 'negative', why: `${account} is at ${money(holds)}.`, account });
    }
  }
  if (worst.difference) {
    const { account, holds } = worst;
    const touches = (request) => effectsOf(request, features, plan.facts).some(([name]) => name === account);
    const count = plan.strange ? 0 : done.filter(touches).length;
    const requests = `${count || 'The'} accepted request${count === 1 ? '' : 's'}`;
    const should = `${requests} put ${account} at ${money(expected[account])}`;
    const why = `${should}, but the wallet shows ${money(holds)}.`;
    breaches.push({ rule: 'exact', why, account });
  }
  return { breaches, created, vanished, overdrawn };
}

/**
 * @param plan      the attack: accounts, facts, strange (see docs/add-a-level.md)
 * @param sent      every request with its key and the status of its answer, null when there was none
 * @param state     what GET /state said afterwards
 * @param features  the features of the wallet
 */
export function judge({ plan, sent, state, features }) {
  const done = happened(sent);
  const expected = expectedBalances({ plan, state, done, features });
  const overLimit = (feature) => feature.tooMuch?.(done, plan.facts ?? {}) ?? [];
  const tooMuch = plan.strange ? [] : features.flatMap(overLimit);
  const forbidden = plan.strange ? [] : features.flatMap((feature) => feature.forbidden?.(done) ?? []);
  const over = sum(tooMuch.map(({ cents }) => cents));
  const balances = compareBalances({ plan, state, expected, done, features });
  const { created, vanished, overdrawn } = balances;

  const breaches = [
    ...(plan.strange ? strangeAmounts(sent) : []),
    ...(over ? [{ rule: 'limits', why: tooMuch.map(({ why }) => why).join(' '), steps: [] }] : []),
    ...forbidden.map((why) => ({ rule: 'forbidden', why, steps: [] })),
    ...brokenKeys(sent),
    ...balances.breaches,
    ...wrongNumbers(sent),
  ];
  return {
    breaches,
    created,
    vanished,
    overdrawn,
    over,
    // Money that was handed out too often can also be missing on a balance. It is the same money, so it
    // counts once.
    lost: created + Math.max(vanished, over) + overdrawn,
    unclear: sent.filter((request) => !answered(request)).length,
  };
}
