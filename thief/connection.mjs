/**
 * CONNECTION: how the thief talks to a wallet, and how it knows that an old request cannot come back.
 *
 * A customer who hears nothing for five seconds asks again. The first request may still wait in the queue
 * of a slow wallet. If it ran after the next /reset, it would move money in a round it does not belong to,
 * and a correct wallet would look robbed. So no request is ever given up: allEnded() waits for every answer.
 */
import { setTimeout as pause } from 'node:timers/promises';

const NO_ANSWER = null;
const GATEWAY_TIMEOUT = 504; // somebody in front of the wallet gave up. The wallet may still be working

/** 5xx, 429 or no answer: the customer does not know what happened. */
const isClear = (status) => status !== NO_ANSWER && status < 500 && status !== 429;

/**
 * @param timeout   milliseconds until the customer asks again
 * @param patience  milliseconds until the thief stops waiting for an old request
 */
export function connect(address, { timeout, patience, tries }) {
  const base = address.replace(/\/$/, '');
  const open = new Set();
  let timeouts = 0;
  let givenUp = false;

  async function ask(path, body, headers) {
    try {
      const response = await fetch(base + path, {
        method: 'POST',
        headers: { 'content-type': 'application/json', ...headers },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(patience),
      });
      await response.arrayBuffer();
      if (response.status === GATEWAY_TIMEOUT) givenUp = true;
      return response.status;
    } catch (error) {
      if (error.name === 'TimeoutError') givenUp = true;
      return NO_ANSWER; // otherwise the wallet has closed the connection
    }
  }

  function askAndRemember(...request) {
    const answer = ask(...request);
    open.add(answer);
    answer.then(() => open.delete(answer));
    return answer;
  }

  /** The first clear answer to any of these attempts, or null after `timeout`. */
  function firstClear(attempts) {
    const clearOnes = attempts.map(async (attempt) => {
      const status = await attempt;
      if (isClear(status)) return status;
      throw new Error('unclear');
    });
    const outOfTime = pause(timeout, 'timeout', { ref: false });
    return Promise.race([Promise.any(clearOnes).catch(() => NO_ANSWER), outOfTime]);
  }

  return {
    async reset(accounts) {
      const status = await ask('/reset', { accounts });
      if (status === null || status > 299) throw new Error(`/reset answered ${status ?? 'nothing'}`);
    },

    /** The status of the answer. No clear one: again with the same key, as a careful customer would. */
    async send({ path, body, key }) {
      const attempts = [];
      for (let attempt = 0; attempt < tries; attempt++) {
        attempts.push(askAndRemember(path, body, { 'idempotency-key': key }));
        const status = await firstClear(attempts);
        if (status === 'timeout') timeouts++;
        else if (status !== NO_ANSWER) return status;
        await pause(50 * 2 ** attempt);
      }
      return NO_ANSWER;
    },

    /** Waits for every old request. False: one of them may still be on its way. */
    async allEnded() {
      await Promise.all(open);
      return !givenUp;
    },

    /** How often a customer had to ask again because nothing came, since the last time this was called. */
    takeTimeouts() {
      const count = timeouts;
      timeouts = 0;
      return count;
    },

    async state() {
      const response = await fetch(`${base}/state`, { signal: AbortSignal.timeout(patience) });
      return response.json();
    },
  };
}
