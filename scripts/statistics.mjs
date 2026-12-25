// Exact statistics for small counts. No approximations, so they also hold for 0 of 10.

function logFactorial(n) {
  let sum = 0;
  for (let i = 2; i <= n; i++) sum += Math.log(i);
  return sum;
}

function logChoose(n, k) {
  return logFactorial(n) - logFactorial(k) - logFactorial(n - k);
}

/** The probability of `hits` or fewer hits in `runs` runs when every run is a hit with probability `rate`. */
function atMost(hits, runs, rate) {
  if (rate <= 0) return 1;
  if (rate >= 1) return hits >= runs ? 1 : 0;
  let sum = 0;
  for (let k = 0; k <= hits; k++) {
    sum += Math.exp(logChoose(runs, k) + k * Math.log(rate) + (runs - k) * Math.log(1 - rate));
  }
  return sum;
}

/** The rate between 0 and 1 where a falling function crosses `target`. */
function whereFalling(fn, target) {
  let low = 0;
  let high = 1;
  for (let i = 0; i < 60; i++) {
    const middle = (low + high) / 2;
    if (fn(middle) > target) low = middle;
    else high = middle;
  }
  return (low + high) / 2;
}

/** Clopper-Pearson: the exact 95 % interval for a rate after `hits` of `runs`. */
export function interval95(hits, runs) {
  const low = hits === 0 ? 0 : whereFalling((rate) => atMost(hits - 1, runs, rate), 0.975);
  const high = hits === runs ? 1 : whereFalling((rate) => atMost(hits, runs, rate), 0.025);
  return [low, high];
}

/**
 * Fisher's exact test, two-sided: how likely a difference at least this large is when both rates are
 * equal.
 */
export function fisher(hitsA, runsA, hitsB, runsB) {
  const hits = hitsA + hitsB;
  const probability = (a) =>
    Math.exp(logChoose(runsA, a) + logChoose(runsB, hits - a) - logChoose(runsA + runsB, hits));
  const observed = probability(hitsA);
  let p = 0;
  for (let a = Math.max(0, hits - runsB); a <= Math.min(hits, runsA); a++) {
    if (probability(a) <= observed * (1 + 1e-9)) p += probability(a);
  }
  return Math.min(1, p);
}
