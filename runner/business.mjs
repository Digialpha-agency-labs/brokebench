/**
 * BUSINESS: an ordinary day in the shop, one request at a time. Without it, a wallet that refuses everything
 * would look safe.
 *
 * Each feature has a `business(shop)` that uses these methods:
 *   must(request)     has to be answered with 200, otherwise the wallet does not work. Returns the key it
 *                     was sent with
 *   holds(when, {})   these accounts have to hold these cents now, otherwise the wallet does not work
 *   later(what, request, status, key?)
 *                     asked at the end of the day. Another refusal than the API says is only noted. "Done" to
 *                     something that has to be refused is a broken rule
 *   startOver({})     finish the day and reset the wallet to these balances
 *
 * A feature can also have `rules`: { 'the rule in words': async (shop) => ... }. Each one starts with
 * reset(). It uses must() and holds() too, but here a wrong answer means "this rule is broken", and
 *   refuses(request, status, key?)
 *                     has to be refused now
 *   allows(request)   true if the wallet does it. For things on which the request says nothing
 */
import { DoesNotWork } from './laravel.mjs';

export async function openForBusiness(address, features) {
  const [plainWallet, ...extraFeatures] = features;
  const run = `business-${Date.now()}`;
  const brokenRules = [];
  const contractNotes = [];
  let refusals = [];
  let count = 0;
  const newKey = () => `${run}-${count++}`;
  const isDone = (status) => status >= 200 && status < 300;

  async function ask(method, path, body, key) {
    const headers = {
      ...(body && { 'content-type': 'application/json' }),
      ...(key && { 'idempotency-key': key }),
    };
    try {
      const response = await fetch(address + path, {
        method,
        headers,
        body: body && JSON.stringify(body),
        signal: AbortSignal.timeout(10_000),
      });
      return { status: response.status, text: await response.text() };
    } catch (error) {
      return { status: 0, text: String(error.message) };
    }
  }

  const shop = {
    tag: String(Date.now()), // makes names of orders and coupons new

    async reset(accounts) {
      const { status } = await ask('POST', '/reset', { accounts });
      if (status < 200 || status > 299) throw new DoesNotWork(`/reset answered ${status}, wanted 200`);
    },

    async must({ path, body }) {
      const key = newKey();
      const { status } = await ask('POST', path, body, key);
      if (status !== 200) throw new DoesNotWork(`${path} answered ${status}, wanted 200`);
      return key;
    },

    async holds(when, wanted) {
      const { status, text } = await ask('GET', '/state');
      let accounts;
      try {
        ({ accounts } = JSON.parse(text));
      } catch {
        // not JSON: handled as "holds nothing"
      }
      const sameBalances = Object.entries(wanted).every(([name, cents]) => accounts?.[name] === cents);
      const isRight = status === 200 && sameBalances;
      if (isRight) return;
      const answer = text.replace(/\s+/g, ' ').slice(0, 160);
      throw new DoesNotWork(`${when}: /state answered ${status} ${answer}, wanted ${JSON.stringify(wanted)}`);
    },

    later(what, request, wantedStatus, key) {
      refusals.push({ what, request, wantedStatus, key });
    },

    async refuses({ path, body }, wantedStatus, key = newKey()) {
      const { status } = await ask('POST', path, body, key);
      if (isDone(status)) throw new DoesNotWork(`${path} answered ${status}, wanted ${wantedStatus}`);
      if (status !== wantedStatus) contractNotes.push(`${path}: ${status}, contract says ${wantedStatus}`);
    },

    async allows({ path, body }) {
      const { status } = await ask('POST', path, body, newKey());
      return status === 200;
    },

    async startOver(accounts) {
      await finishDay();
      await shop.reset(accounts);
    },
  };

  async function finishDay() {
    for (const { what, request, wantedStatus, key } of refusals) {
      const { status } = await ask('POST', request.path, request.body, key ?? newKey());
      if (status === wantedStatus) continue;
      const list = isDone(status) ? brokenRules : contractNotes;
      list.push(`${what}: ${status}, contract says ${wantedStatus}`);
    }
    refusals = [];
  }

  async function checkRules(rules) {
    for (const [rule, check] of Object.entries(rules ?? {})) {
      try {
        await check(shop);
      } catch (error) {
        if (!(error instanceof DoesNotWork)) throw error;
        brokenRules.push(`${rule}: ${error.message}`);
      }
    }
  }

  await plainWallet.business(shop);
  if (extraFeatures.length) await shop.startOver({ ali: 10000, sara: 1000, omid: 1000 });
  for (const feature of extraFeatures) await feature.business(shop);
  await finishDay();
  for (const feature of features) await checkRules(feature.rules);
  return { brokenRules, contractNotes };
}
