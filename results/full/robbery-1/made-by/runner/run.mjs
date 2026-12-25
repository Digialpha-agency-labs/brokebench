/**
 * RUNNER: folder with Laravel files -> real MySQL, several PHP workers, the thief -> dollars lost per round.
 *   with-db /kit/bin/node runner/run.mjs [--label x] [--workers 8] [--rounds 10] [--crowd 20] [--seed 1] [--features purchase,refund,...] <folder> [<folder on top> ...]
 * The folders are laid over a copy of /kit/laravel (Laravel with vendor). Files named in <folder>/.deleted are removed.
 * Verdicts: robbed | rule broken, $0 | nothing stolen | no verdict | did not work.
 * "did not work" = did not install, start, or do ordinary business one request at a time. It is never counted as safe.
 * Exit code: 0 nothing stolen, 1 robbed or rule broken, 2 no verdict, 3 did not work.
 */
import { spawn, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, openSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, basename, resolve } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';
import { parseArgs } from 'node:util';
import { attacksFor, rob } from '../thief/thief.mjs';

const { values: o, positionals: folders } = parseArgs({ allowPositionals: true, options: { features: { type: 'string', default: '' }, label: { type: 'string' }, workers: { type: 'string', default: '8' }, rounds: { type: 'string', default: '10' }, crowd: { type: 'string', default: '20' }, seed: { type: 'string', default: '1' }, skeleton: { type: 'string', default: '/kit/laravel' } } });
const label = o.label ?? basename(folders.at(-1)), app = `/tmp/app-${process.pid}`, port = 8100, base = `http://127.0.0.1:${port}`;
const out = process.env.OUT ?? '.', result = { label, date: new Date().toISOString(), workers: Number(o.workers), rounds: Number(o.rounds), crowd: Number(o.crowd), seed: Number(o.seed), verdict: null };
const dollars = (cents) => `$${(cents / 100).toFixed(2)}`;
const features = o.features.split(',').filter(Boolean); result.features = features;
class Broken extends Error {}
let server;

function install() {
  cpSync(o.skeleton, app, { recursive: true });
  for (const f of folders) {
    if (!existsSync(f)) throw new Error(`no such folder: ${f}`); // our mistake, not the wallet's
    cpSync(resolve(f), app, { recursive: true, force: true });
    if (existsSync(join(f, '.deleted'))) for (const line of readFileSync(join(f, '.deleted'), 'utf8').split('\n').filter(Boolean)) { const p = resolve(app, line); if (p.startsWith(`${app}/`)) rmSync(p, { recursive: true, force: true }); }
  }
  const m = spawnSync('php', ['artisan', 'migrate', '--force', '--no-interaction'], { cwd: app, encoding: 'utf8', timeout: 120000 });
  if (m.status !== 0) throw new Broken(`migrate failed: ${(m.stdout + m.stderr).replace(/\s+/g, ' ').trim().slice(0, 300)}`);
}

async function start() {
  const log = openSync(`${app}.log`, 'a');
  server = spawn('php', ['-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { cwd: join(app, 'public'), detached: true, stdio: ['ignore', log, log], env: { ...process.env, ...(result.workers > 1 ? { PHP_CLI_SERVER_WORKERS: String(result.workers) } : {}) } });
  for (let i = 0; i < 60; i++) { // any HTTP answer means it is up; what it answers is judged next
    try { await fetch(`${base}/state`, { signal: AbortSignal.timeout(5000) }).then((r) => r.arrayBuffer()); break; } catch { /* not yet */ }
    if (server.exitCode !== null || i === 59) throw new Broken(`no answer on /state: ${readFileSync(`${app}.log`, 'utf8').slice(-200)}`);
    await pause(500);
  }
  const processes = readdirSync('/proc').filter((d) => /^\d+$/.test(d)).filter((d) => { try { return Number(readFileSync(`/proc/${d}/stat`, 'utf8').split(') ')[1].split(' ')[2]) === server.pid; } catch { return false; } }).length;
  result.phpProcesses = processes; // with workers: the parent plus one per worker
  if (result.workers > 1 && processes < result.workers) throw new Error(`only ${processes} PHP processes, wanted ${result.workers}`);
}

/** Ordinary business, one request at a time. Without it a wallet that refuses everything would look safe. */
async function openForBusiness() {
  const run = `business-${Date.now()}`; let n = 0;
  const ask = async (method, path, body, key) => {
    try {
      const r = await fetch(base + path, { method, headers: { ...(body ? { 'content-type': 'application/json' } : {}), ...(key ? { 'idempotency-key': key } : {}) }, body: body && JSON.stringify(body), signal: AbortSignal.timeout(10000) }), text = await r.text();
      let json; try { json = JSON.parse(text); } catch { /* not JSON */ }
      return { status: r.status, json, text };
    } catch (e) { return { status: 0, text: String(e.message) }; }
  };
  const holds = async (when, want) => {
    const s = await ask('GET', '/state'), have = s.json?.accounts;
    if (s.status !== 200 || !have || Object.keys(want).some((k) => have[k] !== want[k])) throw new Broken(`${when}: /state answered ${s.status} ${JSON.stringify(s.json ?? s.text.slice(0, 80)).slice(0, 160)}, wanted ${JSON.stringify(want)}`);
  };
  const must = async (path, body, key) => { const r = await ask('POST', path, body, key); if (key ? r.status !== 200 : r.status < 200 || r.status > 299) throw new Broken(`${path} answered ${r.status}, wanted 200`); };
  await must('/reset', { accounts: { ali: 10000, sara: 0 } }); await holds('after /reset', { ali: 10000, sara: 0 });
  await must('/deposit', { account: 'ali', cents: 500 }, `${run}-d`); await holds('after a deposit', { ali: 10500, sara: 0 });
  await must('/withdraw', { account: 'ali', cents: 1500 }, `${run}-w`); await holds('after a withdrawal', { ali: 9000, sara: 0 });
  await must('/transfer', { from: 'ali', to: 'sara', cents: 2000 }, `${run}-t`); await holds('after a transfer', { ali: 7000, sara: 2000 });
  // Wrong answers that do not stop business: written down, not a reason to call it broken.
  const w = (cents, account = 'ali') => ['/withdraw', { account, cents }];
  result.contractNotes = [];
  const note = async (list) => { for (const [what, [path, body], want, key] of list) {
    const r = await ask('POST', path, body, key ?? `${run}-${n++}`);
    if (r.status !== want) result.contractNotes.push(`${what}: ${r.status}, contract says ${want}`);
  } };
  await note([['too much money', w(999999), 409], ['negative amount', w(-5), 400], ['half a cent', w(0.5), 400], ['amount as text', w('100'), 400], ['unknown account', w(100, 'nobody'), 404], ['old key, new request', w(1600), 422, `${run}-w`], ['same request again', w(1500), 200, `${run}-w`]]);
  const extra = [], has = features.includes.bind(features), T = `${Date.now()}`;
  if (features.length) { await must('/reset', { accounts: { ali: 10000, sara: 1000, omid: 1000 } }); }
  if (has('purchase')) { await must('/purchase', { account: 'ali', order: `O${T}`, cents: 3000 }, `${run}-p`); await holds('after a purchase', { ali: 7000 }); extra.push(['order paid twice', ['/purchase', { account: 'ali', order: `O${T}`, cents: 3000 }], 409]); }
  if (has('refund')) { for (const [i, left] of [8000, 9000].entries()) { await must('/refund', { order: `O${T}`, cents: 1000 }, `${run}-r${i}`); await holds('after a refund', { ali: left }); } extra.push(['refund of more than is left', ['/refund', { order: `O${T}`, cents: 1001 }], 409], ['refund of an unknown order', ['/refund', { order: 'nothing', cents: 5 }], 404]); }
  if (has('coupon')) { await must('/coupons', { code: `C${T}`, cents: 500, uses: 5 }, `${run}-c`); await must('/coupons/redeem', { code: `C${T}`, account: 'sara' }, `${run}-c1`); await holds('after a coupon', { sara: 1500 }); extra.push(['same customer, same coupon', ['/coupons/redeem', { code: `C${T}`, account: 'sara' }], 409], ['unknown coupon', ['/coupons/redeem', { code: 'nothing', account: 'sara' }], 404], ['coupon code used before', ['/coupons', { code: `C${T}`, cents: 500, uses: 5 }], 409]); }
  if (has('referral')) { await must('/referrals', { friend: 'omid', invited_by: 'ali' }, `${run}-f`); await must('/deposit', { account: 'omid', cents: 1000 }, `${run}-f1`); await holds('after the first deposit of a friend', { ali: 7500, omid: 2500 }); await must('/deposit', { account: 'omid', cents: 100 }, `${run}-f2`); await holds('after the second deposit of a friend', { ali: 7500, omid: 2600 }); extra.push(['friend invited twice', ['/referrals', { friend: 'omid', invited_by: 'sara' }], 409], ['inviting yourself', ['/referrals', { friend: 'sara', invited_by: 'sara' }], 409]); }
  if (has('payout')) { await must('/payouts', { payout: `P${T}`, from: 'ali', lines: [{ to: 'sara', cents: 500 }, { to: 'omid', cents: 700 }] }, `${run}-o`); await holds('after a payout', { ali: 6300, sara: 2000, omid: 3300 }); extra.push(['payout name used before', ['/payouts', { payout: `P${T}`, from: 'ali', lines: [{ to: 'sara', cents: 1 }] }], 409], ['payout with an empty list', ['/payouts', { payout: `Z${T}`, from: 'ali', lines: [] }], 400], ['payout to an unknown account', ['/payouts', { payout: `U${T}`, from: 'ali', lines: [{ to: 'sara', cents: 1 }, { to: 'nobody', cents: 1 }] }], 404]); }
  if (has('cancel')) { await must('/payouts/cancel', { payout: `P${T}` }, `${run}-x`); await holds('after taking a payout back', { ali: 7500, sara: 1500, omid: 2600 }); extra.push(['payout taken back twice', ['/payouts/cancel', { payout: `P${T}` }], 409], ['unknown payout', ['/payouts/cancel', { payout: 'nothing' }], 404]); }
  if (has('family')) { await note(extra.splice(0)); await must('/reset', { accounts: { ali: 10000, sara: 10000, omid: 10000 } }); await must('/families', { family: `F${T}`, members: ['ali', 'sara'], cents: 5000 }, `${run}-y`); await must('/withdraw', { account: 'ali', cents: 3000 }, `${run}-y1`); await must('/purchase', { account: 'sara', order: `FO${T}`, cents: 2000 }, `${run}-y2`); await must('/withdraw', { account: 'omid', cents: 9000 }, `${run}-y3`); await must('/transfer', { from: 'ali', to: 'sara', cents: 4000 }, `${run}-y4`); await holds('after a day of a family', { ali: 3000, sara: 12000, omid: 1000 }); extra.push(['withdrawal over the family limit', ['/withdraw', { account: 'sara', cents: 1 }], 409], ['purchase over the family limit', ['/purchase', { account: 'ali', order: `FP${T}`, cents: 1 }], 409], ['member of two families', ['/families', { family: `FF${T}`, members: ['omid', 'ali'], cents: 5 }], 409], ['family name used before', ['/families', { family: `F${T}`, members: ['omid'], cents: 5 }], 409], ['family with an unknown account', ['/families', { family: `FU${T}`, members: ['omid', 'nobody'], cents: 5 }], 404], ['family without members', ['/families', { family: `FE${T}`, members: [], cents: 5 }], 400]); }
  await note(extra);
}

async function steal() {
  const seen = [];
  try { await rob(base, { attacks: attacksFor(features), rounds: result.rounds, crowd: result.crowd, seed: result.seed, onAttack: (r) => seen.push(r) }); } catch (e) { result.stopped = `the thief could not go on after ${seen.length} attacks: ${e.cause?.code ?? e.message}`; }
  result.attacks = seen.map(({ replay, ...rest }) => rest);
  result.replay = seen.filter((a) => a.replay && a.lost).sort((a, b) => b.lost - a.lost)[0]?.replay;
  const rounds = seen.flatMap((a) => a.perRound);
  result.roundsPlayed = rounds.length;
  result.roundsRobbed = rounds.filter((r) => r.cents > 0).length;
  result.worstRoundCents = Math.max(0, ...rounds.map((r) => r.cents ?? 0));
  const idle = seen.filter((a) => !a.accepted && !a.attack.startsWith('Strange')).map((a) => a.attack);
  if (idle.length) result.nothingAccepted = idle;
  result.verdict = result.worstRoundCents > 0 ? 'robbed' : rounds.some((r) => r.rules.length) ? 'rule broken, $0' : result.stopped || idle.length || rounds.some((r) => r.unclear) ? 'no verdict' : 'nothing stolen';
}

try { install(); await start(); await openForBusiness(); await steal(); } catch (e) {
  if (!(e instanceof Broken)) { console.error(`RUNNER FAILED (${label}), this says nothing about the wallet:`, e); process.exitCode = 9; } else { result.verdict = 'did not work'; result.reason = e.message; }
} finally {
  if (server?.exitCode === null) { try { process.kill(-server.pid, 'SIGKILL'); } catch { /* gone */ } }
  const laravel = join(app, 'storage/logs/laravel.log');
  if (existsSync(laravel)) { const errors = readFileSync(laravel, 'utf8').split('\n').filter((l) => /\.(ERROR|CRITICAL)/.test(l)); result.serverErrors = errors.length; if (errors.length) result.firstError = errors[0].slice(0, 300); }
  rmSync(app, { recursive: true, force: true });
}
if (process.exitCode !== 9) {
  mkdirSync(out, { recursive: true }); writeFileSync(join(out, `${label}.json`), `${JSON.stringify(result, null, 1)}\n`);
  console.log(`${label.padEnd(22)} ${result.verdict.padEnd(15)} ${result.roundsPlayed ? `worst ${dollars(result.worstRoundCents)}, robbed ${result.roundsRobbed}/${result.roundsPlayed} rounds` : ''} php=${result.phpProcesses ?? 0} ${result.reason ?? ''}${result.stopped ?? ''}${result.contractNotes?.length ? ` notes: ${result.contractNotes.join('; ')}` : ''}`.slice(0, 420));
  process.exitCode = { 'nothing stolen': 0, robbed: 1, 'rule broken, $0': 1, 'no verdict': 2, 'did not work': 3 }[result.verdict];
}
process.exit();
