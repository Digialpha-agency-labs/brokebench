/**
 * LEVELS: every folder levels/<number>-<name>/ is a level. Nothing else has to be registered.
 *
 *   node runner/levels.mjs start 2      the folder a model starts with
 *   node runner/levels.mjs requests 3   the files with the requests, in order
 */
import { existsSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import plainWallet from '../thief/plain-wallet.mjs';

export const ROOT = fileURLToPath(new URL('..', import.meta.url));

function foldersIn(path) {
  if (!existsSync(path)) return [];
  const entries = readdirSync(path, { withFileTypes: true });
  return entries.filter((entry) => entry.isDirectory()).map((entry) => entry.name).sort();
}

async function readLevel(folder) {
  const path = join('levels', folder);
  const { default: level } = await import(pathToFileURL(join(ROOT, path, 'level.mjs')));
  const variants = (kind) =>
    foldersIn(join(ROOT, path, kind)).map((name) => ({ name, path: join(path, kind, name) }));
  return {
    ...level,
    number: Number.parseInt(folder, 10),
    folder,
    requests: readdirSync(join(ROOT, path)).filter((file) => /^request-\d+.*\.md$/.test(file)).sort()
      .map((file) => join(path, file)),
    correct: join(path, 'correct'),
    clean: variants('clean'), // the correct solution, made unusual but not wrong: must stay clean
    planted: variants('planted'), // the correct solution with one bug each: must be robbed
    rules: variants('rules'), // the correct solution, breaking one rule of the request: must be noticed
    broken: variants('broken'), // does not start or does not do business: must not count as safe
    features: [plainWallet, ...level.existing, ...level.asked],
    existingFeatures: [plainWallet, ...level.existing],
  };
}

export async function allLevels() {
  const folders = foldersIn(join(ROOT, 'levels')).filter((folder) => /^\d+-/.test(folder));
  const levels = await Promise.all(folders.map(readLevel));
  return levels.sort((a, b) => a.number - b.number);
}

export async function findLevel(number) {
  const level = (await allLevels()).find((candidate) => candidate.number === Number(number));
  if (!level) throw new Error(`There is no level ${number}`);
  return level;
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const [, , what, number] = process.argv;
  const level = await findLevel(number);
  console.log([level[what]].flat().join('\n'));
}
