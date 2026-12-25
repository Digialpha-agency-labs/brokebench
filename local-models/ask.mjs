/**
 * ASK A LOCAL MODEL: the counterpart of scripts/ask-model.sh. Runs in the closed box next to llama-server.
 *
 *   node local-models/ask.mjs <model name> <level> <number of the run>
 *
 * Every request of a level is a new session that finds only the code the session before left behind. One attempt.
 * Writes $OUT/<run id>/ in the shape of the first table: run.json, step-n.patch, wallet/ and the conversation.
 */
import { spawnSync } from 'node:child_process';
import {
  appendFileSync, cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative } from 'node:path';
import { findLevel } from '../runner/levels.mjs';
import { work } from './agent.mjs';

const MAX_TURNS = 80;
const MINUTES_PER_REQUEST = Number(process.env.MINUTES_PER_REQUEST ?? 45);
const SERVER = process.env.LLAMA_SERVER ?? 'http://127.0.0.1:8080';
const LARAVEL = process.env.LARAVEL ?? '/kit/laravel';

const [model, levelNumber, runNumber] = process.argv.slice(2);
const level = await findLevel(levelNumber);
const id = `local-${model.toLowerCase()}-l${level.number}-${String(runNumber).padStart(2, '0')}`;
const result = join(process.env.OUT ?? '/out', id);
if (existsSync(result)) throw new Error(`run ${id} exists: one attempt per run`);
mkdirSync(result, { recursive: true });

async function chat({ messages, tools, deadline }) {
  const response = await fetch(`${SERVER}/v1/chat/completions`, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ messages, tools, seed: Number(runNumber) }),
    signal: AbortSignal.timeout(Math.max(1, deadline - Date.now())),
  });
  const body = await response.json();
  if (!response.ok) throw new Error(`model server ${response.status}: ${body.error?.message ?? 'no reason given'}`);
  const [choice] = body.choices;
  return { message: choice.message, finish: choice.finish_reason, tokens: body.usage?.completion_tokens ?? 0 };
}

const filesIn = (folder) =>
  readdirSync(folder, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile())
    .map((entry) => relative(folder, join(entry.parentPath, entry.name)));

const same = (a, b) => existsSync(a) && existsSync(b) && readFileSync(a).equals(readFileSync(b));

/** Only what the model added or changed, and the names of what it deleted. The file tools cannot delete. */
function keepChanges(before, after, target) {
  mkdirSync(target);
  for (const file of filesIn(after).filter((name) => !same(join(before, name), join(after, name)))) {
    mkdirSync(dirname(join(target, file)), { recursive: true });
    cpSync(join(after, file), join(target, file));
  }
  const deleted = filesIn(before).filter((file) => !existsSync(join(after, file)));
  writeFileSync(join(target, '.deleted'), deleted.map((file) => `./${file}\n`).join(''));
}

const workplace = mkdtempSync(join(tmpdir(), 'work-'));
const start = join(workplace, 'start');
const previous = join(workplace, 'a');
const shop = join(workplace, 'b');
cpSync(LARAVEL, start, { recursive: true, filter: (path) => relative(LARAVEL, path) !== 'vendor' });
cpSync(level.start, start, { recursive: true });
cpSync(start, shop, { recursive: true });

const steps = [];
for (const [i, file] of level.requests.entries()) {
  const step = i + 1;
  cpSync(shop, previous, { recursive: true });
  const started = Date.now();
  const { result: ending, turns, outputTokens, tools, lastWords } = await work({
    chat,
    folder: shop,
    request: readFileSync(file, 'utf8'),
    maxTurns: MAX_TURNS,
    deadline: started + MINUTES_PER_REQUEST * 60_000,
    onMessage: (message) => appendFileSync(join(result, `events-${step}.jsonl`), `${JSON.stringify(message)}\n`),
  });
  const seconds = Math.round((Date.now() - started) / 1000);
  steps.push({
    step, result: ending, is_error: ending !== 'success', usd: 0, seconds, turns, models: [model],
    output_tokens: outputTokens, tools, last_words: lastWords,
  });
  const patch = spawnSync('diff', ['-ruN', 'a', 'b'], { cwd: workplace, encoding: 'utf8', maxBuffer: 1 << 28 });
  writeFileSync(join(result, `step-${step}.patch`), patch.stdout);
  const total = steps.reduce((sum, one) => sum + one.seconds, 0);
  const summary = { model, level: level.number, usd: 0, seconds: total, steps };
  writeFileSync(join(result, 'run.json'), JSON.stringify(summary, null, 1));
  console.log(id, step, ending, `${seconds} s`, `${turns} turns`);
  if (ending !== 'success') break;
}
keepChanges(start, shop, join(result, 'wallet'));
