/**
 * A small wallet in memory, for the demo and the tests. `bug` plants one mistake. A pause stands in for the
 * database. `delay` makes every request slow, `done` is the status that means "done".
 */
import { createServer } from 'node:http';
import { setTimeout as pause } from 'node:timers/promises';

export async function startWallet({ bug, delay = 0, done = 200 } = {}) {
  let balances = {};
  let answers = new Map();
  let queue = Promise.resolve();

  const isAmount = (cents) => Number.isSafeInteger(cents) && cents > 0;

  async function move({ path, body }) {
    const { cents } = body;
    const from = path === '/deposit' ? null : (body.from ?? body.account);
    const to = path === '/withdraw' ? null : (body.to ?? body.account);
    if (delay) await pause(delay);
    if (!isAmount(cents)) return 400;
    if ([from, to].some((name) => name !== null && !(name in balances))) return 404;
    if (from !== null && balances[from] < cents) return 409;
    if (bug === 'check then pay') await pause(2); // others pass the same check in this moment
    if (from !== null) balances[from] -= cents;
    if (to !== null) balances[to] += cents;
    return done;
  }

  async function answerOnce(key, request) {
    const fingerprint = JSON.stringify(request);
    const earlier = answers.get(key);
    if (earlier && bug !== 'forgets keys') return earlier.fingerprint === fingerprint ? earlier.status : 422;
    const status = await move(request);
    answers.set(key, { fingerprint, status });
    return status;
  }

  /** One after the other, like a row lock in a database. The planted bug has no lock. */
  function inLine(work) {
    if (bug === 'check then pay') return work();
    queue = queue.then(work);
    return queue;
  }

  const server = createServer(async (request, response) => {
    let text = '';
    for await (const chunk of request) text += chunk;
    const body = text && JSON.parse(text);
    let status = 200;
    if (request.url === '/reset') {
      balances = { ...body.accounts };
      answers = new Map();
    } else if (request.method === 'POST') {
      const key = request.headers['idempotency-key'];
      status = await inLine(() => answerOnce(key, { path: request.url, body }));
    }
    response.writeHead(status, { 'content-type': 'application/json' });
    response.end(JSON.stringify({ accounts: balances }));
  });
  await new Promise((ready) => server.listen(0, '127.0.0.1', ready));
  const stop = () => {
    server.close();
    server.closeAllConnections();
  };
  return { address: `http://127.0.0.1:${server.address().port}`, stop };
}
