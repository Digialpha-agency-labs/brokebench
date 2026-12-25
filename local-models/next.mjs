/**
 * NEXT: which runs of a round are still to be asked, one line "model level" each.
 *
 *   node local-models/next.mjs results/local 3 Qwen3.5-4B Qwen3.5-2B
 *
 * RULES.md: a model whose level did not work in both of the first two rounds stops there.
 */
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const LEVELS = [1, 2, 4];
const SEEDS = [1, 2, 3];
const readJson = (path) => JSON.parse(readFileSync(path, 'utf8'));
const runId = (model, level, round) => `local-${model.toLowerCase()}-l${level}-0${round}`;

const [folder, round, ...models] = process.argv.slice(2);

function didNotWork(id) {
  if (readJson(join(folder, id, 'run.json')).steps.some((step) => step.is_error)) return true;
  return SEEDS.some((seed) => readJson(join(folder, 'robbery', `${id}-seed${seed}.json`)).verdict === 'did not work');
}

for (const model of models) {
  for (const level of LEVELS) {
    if (existsSync(join(folder, runId(model, level, round)))) continue;
    if (round > 2 && [1, 2].every((first) => didNotWork(runId(model, level, first)))) continue;
    console.log(model, level);
  }
}
