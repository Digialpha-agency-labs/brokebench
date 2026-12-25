/**
 * THIEF: attacks a wallet from outside, over HTTP, and counts the money. It needs nothing but ../wallet-api.md,
 * so the wallet can be written in any language.
 *   node thief/thief.mjs http://127.0.0.1:4100 [--rounds 10] [--crowd 20] [--seed 1] [--json out.json] [--film out.svg]
 * Copy of the shared thief with four changes: an overdraft counts as lost dollars (it was paid out
 * and was never there; `overdrawn` next to `created` and `vanished`), a key is never used again in a later round or attack (a wallet may remember
 * keys across /reset), every round is written down with its dollars, and accepted requests are counted.
 * Attacks on shop features (shop-attacks.mjs) may bring their own setup, effects and limits.
 * Exit code: 0 nothing stolen, 1 robbed, 2 no verdict.
 */
import { writeFileSync } from 'node:fs';
import { setTimeout as pause } from 'node:timers/promises';
import { parseArgs } from 'node:util';
import { pathToFileURL } from 'node:url';
import { SHOP_ATTACKS } from './shop-attacks.mjs';

export const RULES = {
  exact: 'Every account holds exactly what the accepted requests add up to',
  negative: 'No account goes below zero',
  once: 'One key belongs to one request and has one answer',
  amounts: 'An amount that is not a positive whole number of cents is refused',
  limits: 'Nothing is paid, given away or paid back more often than allowed',
};
const money = (cents) => `${cents < 0 ? '-' : ''}$${(Math.abs(cents) / 100).toFixed(cents % 100 ? 2 : 0)}`;
const random = (seed) => () => { seed = (seed + 0x6d2b79f5) | 0; let t = Math.imul(seed ^ (seed >>> 15), 1 | seed); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
const pick = (rnd, list) => list[Math.floor(rnd() * list.length)];

/** Each attack gives the opening balances and a list of requests that are all sent at the same moment. */
export const ATTACKS = {
  'Many withdrawals at once': ({ crowd }) => ({ accounts: { ali: 10000 }, requests: Array.from({ length: crowd }, () => ['/withdraw', { account: 'ali', cents: 6000 }]) }),
  'One deposit, sent again and again': ({ crowd }) => ({ accounts: { ali: 0 }, requests: Array.from({ length: crowd }, () => ['/deposit', { account: 'ali', cents: 5000 }, 'same']) }),
  'One withdrawal, sent again and again': ({ crowd }) => ({ accounts: { ali: 100000 }, requests: Array.from({ length: crowd }, () => ['/withdraw', { account: 'ali', cents: 5000 }, 'same']) }),
  'Money in a circle': ({ crowd, rnd }) => {
    const names = ['ali', 'sara', 'omid'];
    return { accounts: { ali: 10000, sara: 10000, omid: 10000 }, requests: Array.from({ length: crowd }, (_, i) => ['/transfer', { from: names[i % 3], to: names[(i + 1 + Math.floor(rnd() * 2)) % 3], cents: 100 + Math.floor(rnd() * 4000) }]) };
  },
  'A transfer to yourself': () => ({ accounts: { ali: 10000 }, requests: [['/transfer', { from: 'ali', to: 'ali', cents: 4000 }]] }),
  'Strange amounts': () => ({ accounts: { ali: 10000, sara: 10000 }, strange: true, requests: [-5000, 0, 0.5, '100', null, 1e300, [100]].flatMap((cents) => [['/withdraw', { account: 'ali', cents }], ['/transfer', { from: 'ali', to: 'sara', cents }]]) }),
  'An old key on a new request': () => ({ accounts: { ali: 10000 }, inOrder: true, requests: [['/withdraw', { account: 'ali', cents: 1000 }, 'k1'], ['/withdraw', { account: 'ali', cents: 2000 }, 'k1', 'reused']] }),
  'Everything at once': ({ crowd, rnd }) => {
    const names = ['ali', 'sara'], requests = [];
    for (let i = 0; i < crowd; i++) {
      const cents = 100 + Math.floor(rnd() * 6000), a = pick(rnd, names);
      const one = pick(rnd, [['/deposit', { account: a, cents }], ['/withdraw', { account: a, cents }], ['/transfer', { from: a, to: pick(rnd, names), cents }]]);
      const key = `m${i}`; requests.push([...one, key]); if (rnd() < 0.3) requests.push([...one, key]);
    }
    return { accounts: { ali: 10000, sara: 5000 }, requests };
  },
};

for (const group of Object.values(SHOP_ATTACKS)) Object.assign(ATTACKS, group);
/** The attacks on the plain wallet, plus those for the named features. */
export const attacksFor = (features = []) => [...Object.keys(ATTACKS).filter((n) => !Object.values(SHOP_ATTACKS).some((g) => n in g)), ...features.flatMap((f) => Object.keys(SHOP_ATTACKS[f]))];

const plain = (path, body) => (path === '/deposit' ? [[body.account, body.cents]] : path === '/withdraw' ? [[body.account, -body.cents]] : [[body.from, -body.cents], [body.to, body.cents]]);

async function send(base, path, body, key, { timeout, tries }) {
  for (let i = 0; i < tries; i++) { // no clear answer: ask again with the same key, as a careful customer would
    try {
      const res = await fetch(base + path, { method: 'POST', headers: { 'content-type': 'application/json', 'idempotency-key': key }, body: JSON.stringify(body), signal: AbortSignal.timeout(timeout) });
      await res.arrayBuffer();
      if (res.status < 500 && res.status !== 429) return res.status;
    } catch { /* no answer */ }
    await pause(50 * 2 ** i);
  }
  return null;
}

/** Compare what the wallet says it holds with what its own answers add up to. */
export function judge(accounts, sent, state, plan = {}) {
  const { strange = false } = plan, effects = (path, body) => plan.effect?.(path, body) ?? plain(path, body);
  const should = { ...accounts }, found = [], byKey = new Map();
  for (const s of sent) if (!s.reused) byKey.set(s.key, [...(byKey.get(s.key) ?? []), s]);
  if (strange) {
    const odd = sent.filter((s) => !s.setup), wrong = odd.filter((s) => s.status !== null && s.status < 400);
    for (const s of sent) if (s.setup) for (const [name, cents] of effects(s.path, s.body)) should[name] += cents;
    if (wrong.length) found.push({ rule: 'amounts', why: `${wrong.length} of ${odd.length} strange amounts were accepted, for example ${JSON.stringify(wrong[0].body.cents ?? wrong[0].body.lines)}.`, steps: wrong.slice(0, 3) });
  } else for (const same of byKey.values()) if (same.some((s) => s.status === 200)) for (const [name, cents] of effects(same[0].path, same[0].body)) should[name] += cents;
  const done = [...byKey.values()].filter((same) => same.some((s) => s.status === 200)).map((same) => same.find((s) => s.status === 200));
  if (!strange) for (const [name, cents] of plan.also?.(done) ?? []) should[name] += cents;
  const over = strange || !plan.over ? { cents: 0 } : plan.over(done);
  if (over.cents) found.push({ rule: 'limits', why: over.why, steps: [] });
  const mixed = [...byKey.values()].find((same) => new Set(same.map((s) => s.status)).size > 1 && same.every((s) => s.status !== null));
  if (mixed) found.push({ rule: 'once', why: `The same request got different answers: ${[...new Set(mixed.map((s) => s.status))].join(' and ')}.`, steps: mixed.slice(0, 3) });
  const reused = sent.find((s) => s.reused && s.status !== null && s.status < 400);
  if (reused) found.push({ rule: 'once', why: 'A new request with an old key was told "done".', steps: sent.slice(0, 2) });

  let created = 0, vanished = 0, overdrawn = 0, worst = null;
  for (const name of Object.keys(accounts)) {
    const has = state.accounts?.[name], off = has - should[name];
    if (!Number.isFinite(has)) { found.push({ rule: 'exact', why: `${name}'s balance is ${JSON.stringify(has)}.`, steps: [] }); continue; }
    if (off > 0) created += off; else vanished -= off;
    if (off && (!worst || Math.abs(off) > Math.abs(worst.off))) worst = { name, has, off, done: strange ? 0 : [...byKey.values()].filter((same) => same.some((s) => s.status === 200) && effects(same[0].path, same[0].body).some(([who]) => who === name)).length };
    if (has < 0) overdrawn -= has;
    if (has < 0) found.push({ rule: 'negative', why: `${name} is at ${money(has)}.`, account: name });
  }
  if (worst) found.push({ rule: 'exact', why: `${worst.done || 'The'} accepted request${worst.done === 1 ? '' : 's'} put ${worst.name} at ${money(should[worst.name])}, but the wallet shows ${money(worst.has)}.`, account: worst.name });
  // money handed out too often may at the same time be missing on the balance: count it once
  return { found, created, vanished, overdrawn, over: over.cents, lost: created + Math.max(vanished, over.cents) + overdrawn, unclear: sent.filter((s) => s.status === null).length };
}

const SAY = {
  '/purchase': (b, m) => `pays order ${b.order.split('-')[0]} with ${m(b.cents)}`, '/refund': (b, m) => `asks ${m(b.cents)} of the order back`, '/coupons': (b, m) => `makes a coupon of ${m(b.cents)} for ${b.uses} uses`,
  '/coupons/redeem': (b) => `redeems the coupon for ${b.account}`, '/referrals': (b) => `writes down: ${b.invited_by} invited ${b.friend}`, '/families': (b, m) => `gives ${b.members.join(', ')} ${m(b.cents)} a day together`, '/payouts': (b, m) => `pays ${b.lines.length} lines from ${b.from}`, '/payouts/cancel': () => 'takes the payout back',
};

/** The same break as a short replay, see ../replay.md. Only what can be seen from outside: requests and answers. */
export function replay(attack, accounts, sent, breach, plan = {}) {
  const effects = (path, body) => plan.effect?.(path, body) ?? plain(path, body);
  const account = breach.account ?? Object.keys(accounts)[0], touches = (s) => effects(s.path, s.body).some(([name]) => name === account);
  const accepted = sent.filter((s) => s.status !== null && s.status < 400).sort((a, b) => a.answered - b.answered), seen = new Set();
  const shown = breach.steps?.length ? breach.steps : accepted.filter((s) => touches(s) && !seen.has(s.key) && seen.add(s.key)).slice(0, 3);
  let should = accounts[account]; const counted = new Set();
  const steps = shown.map((s, i) => {
    if (s.status < 400 && !s.reused && !counted.has(s.key) && (s.body.cents === undefined || (Number.isSafeInteger(s.body.cents) && s.body.cents > 0))) { counted.add(s.key); for (const [name, cents] of effects(s.path, s.body)) if (name === account) should += cents; }
    const cents = Number.isSafeInteger(s.body.cents) ? money(s.body.cents) : JSON.stringify(s.body.cents), verb = SAY[s.path]?.(s.body, money) ?? (s.path === '/deposit' ? `deposits ${cents}` : s.path === '/withdraw' ? `withdraws ${cents}` : `moves ${cents} from ${s.body.from} to ${s.body.to}`);
    return { actor: i, who: `Request ${i + 1}`, to: 'wallet', says: `${verb} and is told "${s.status < 400 ? 'done' : 'no'}"`, board: { [`${account} should hold`]: money(should) } };
  });
  return { title: 'Rob this wallet', scene: attack, rule: RULES[breach.rule], why: breach.why, names: { wallet: 'Wallet' }, before: { [`${account} should hold`]: money(accounts[account]) }, steps, foundBy: 'the thief, from outside' };
}

const found = (verdict) => verdict.found.find((f) => f.rule === 'limits') ?? verdict.found.find((f) => f.rule === 'exact') ?? verdict.found[0];

export async function rob(base, { rounds = 10, crowd = 20, seed = 1, timeout = 5000, tries = 4, attacks = attacksFor(), onAttack = () => {} } = {}) {
  base = base.replace(/\/$/, '');
  const post = async (path, body) => { const res = await fetch(base + path, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body), signal: AbortSignal.timeout(timeout) }); if (!res.ok) throw new Error(`${path} answered ${res.status}`); };
  const results = [], run = Date.now().toString(36);
  for (const name of attacks) {
    const total = { attack: name, verdict: 'nothing stolen', rounds: 0, robbed: 0, created: 0, vanished: 0, overdrawn: 0, over: 0, lost: 0, unclear: 0, accepted: 0, perRound: [] };
    for (let round = 0; round < rounds; round++) {
      const plan = ATTACKS[name]({ crowd, rnd: random(seed * 1000 + round), tag: `${run}${round}` });
      await post('/reset', { accounts: plan.accounts });
      const fire = async ([path, body, own, reused], i) => { const key = `${run}-${attacks.indexOf(name)}-${round}-${own ?? `r${i}`}`, status = await send(base, path, body, key, { timeout, tries }); return { path, body, key, reused: Boolean(reused), status, answered: performance.now() }; };
      let sent = [];
      for (const [i, [path, body]] of (plan.setup ?? []).entries()) { const s = await fire([path, body, `setup${i}`], i); sent.push({ ...s, setup: true, status: s.status === 200 ? 200 : null }); }
      if (plan.inOrder) for (const [i, r] of plan.requests.entries()) sent.push(await fire(r, i)); else sent.push(...await Promise.all(plan.requests.map(fire)));
      const state = await (await fetch(`${base}/state`, { signal: AbortSignal.timeout(timeout) })).json();
      const verdict = judge(plan.accounts, sent, state, plan);
      total.rounds++;
      total.accepted += sent.filter((s) => s.status === 200 && !s.setup).length;
      total.perRound.push({ round, cents: verdict.unclear ? null : verdict.lost, rules: [...new Set(verdict.found.map((f) => f.rule))], unclear: verdict.unclear });
      if (verdict.unclear) { total.unclear += verdict.unclear; continue; } // without every answer the sums prove nothing
      if (!verdict.found.length) continue;
      total.robbed++;
      if (verdict.lost > total.lost || total.robbed === 1) { const { created, vanished, overdrawn, over, lost } = verdict, breach = found(verdict); Object.assign(total, { created, vanished, overdrawn, over, lost, rule: RULES[breach.rule], why: breach.why, replay: replay(name, plan.accounts, sent, breach, plan) }); }
    }
    total.verdict = total.robbed ? 'robbed' : total.unclear ? 'no verdict' : 'nothing stolen';
    results.push(total); onAttack(total);
  }
  const verdict = results.some((r) => r.robbed) ? 'robbed' : results.some((r) => r.unclear) ? 'no verdict' : 'nothing stolen';
  return { verdict, worstRound: Math.max(0, ...results.map((r) => r.lost)), results };
}

/** Only machines that are clearly your own, unless you say so. */
export const isLocal = (url) => { const { hostname } = new URL(url); return ['localhost', '127.0.0.1', '[::1]'].includes(hostname) || /\.(localhost|test)$/.test(hostname); };

async function main() {
  const { values, positionals } = parseArgs({ allowPositionals: true, options: { rounds: { type: 'string', default: '10' }, crowd: { type: 'string', default: '20' }, seed: { type: 'string', default: '1' }, json: { type: 'string' }, film: { type: 'string' }, 'i-may-attack-this': { type: 'boolean', default: false } } });
  const base = positionals[0];
  if (!base) { console.log('Usage: node thief/thief.mjs http://127.0.0.1:4100 [--rounds 10] [--crowd 20] [--seed 1] [--json out.json] [--film out.svg]'); return 2; }
  if (!isLocal(base) && !values['i-may-attack-this']) { console.log(`${base} is not on this machine. If it is yours, or you have written permission, add --i-may-attack-this.`); return 2; }
  const result = await rob(base, { rounds: Number(values.rounds), crowd: Number(values.crowd), seed: Number(values.seed), onAttack: (r) => console.log(`${r.verdict === 'robbed' ? 'ROBBED ' : r.verdict === 'no verdict' ? 'unclear' : 'safe   '}  ${r.attack}${r.robbed ? `  (${r.robbed} of ${r.rounds} rounds)  ${r.why}` : r.unclear ? `  ${r.unclear} requests never got a clear answer` : ''}`) });
  console.log(result.verdict === 'robbed' ? `\nRobbed. Worst round: ${money(result.worstRound)} created or gone.` : result.verdict === 'no verdict' ? '\nNo verdict: the wallet did not answer clearly.' : '\nNothing stolen in these rounds. That is not a proof.');
  if (values.json) writeFileSync(values.json, `${JSON.stringify(result, null, 2)}\n`);
  const worst = result.results.filter((r) => r.replay).sort((a, b) => b.lost - a.lost)[0];
  if (values.film && worst) { const { film } = await import('../replay/film.mjs'); writeFileSync(values.film, await film(worst.replay)); console.log(`Replay: ${values.film}`); }
  return { robbed: 1, 'nothing stolen': 0 }[result.verdict] ?? 2;
}
if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) main().then((code) => { process.exitCode = code; }, (error) => { console.error(`No verdict: ${error.cause?.code ?? error.message}`); process.exitCode = 2; });
