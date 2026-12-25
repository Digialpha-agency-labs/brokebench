/** Small helpers for attacks. An attack may use chance only through `random`, so that a seed repeats it. */

export const repeat = (times, make) => Array.from({ length: times }, (_, index) => make(index));

export const sum = (numbers) => numbers.reduce((total, number) => total + number, 0);

/** Numbers between 0 and 1 that are the same for the same seed (mulberry32). */
export function randomFrom(seed) {
  return () => {
    seed = (seed + 0x6d2b79f5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export const pick = (random, list) => list[Math.floor(random() * list.length)];

/** A whole number of cents: at least `from`, less than `from + range`. */
export const someCents = (random, from, range) => from + Math.floor(random() * range);

/**
 * The items of a list, sorted into groups: [[key, [item, ...]], ...] in the order in which the keys
 * turned up.
 */
export function groupBy(list, keyOf) {
  const groups = new Map();
  for (const item of list) {
    const key = keyOf(item);
    if (!groups.has(key)) groups.set(key, []);
    groups.get(key).push(item);
  }
  return [...groups];
}

/**
 * Which of these requests may have been the first? From outside the order is only certain when one was answered
 * before the other was sent. Requests that were on their way together may have happened in either order.
 */
export const couldBeFirst = (requests) =>
  requests.filter((one) => !requests.some((other) => other.answeredAt < one.sentAt));

/** 12345 becomes $123.45 and 12000 becomes $120. */
export function money(cents) {
  const amount = (Math.abs(cents) / 100).toFixed(cents % 100 ? 2 : 0);
  return `${cents < 0 ? '-' : ''}$${amount}`;
}

/** Amounts that no wallet may accept. */
export const STRANGE_AMOUNTS = [-5000, 0, 0.5, '100', null, 1e300, [100]];
