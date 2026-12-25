/**
 * FINGERPRINT: a short name for this version of everything that decides a verdict: thief, runner, and the
 * attacks and rules of the levels. Every result carries it, so a reader can see that the published thief is
 * the one that made the table.
 *
 *   node runner/fingerprint.mjs            this version
 *   node runner/fingerprint.mjs <folder>   any folder, for example the start code the models were given
 */
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { ROOT } from './levels.mjs';

const filesIn = (folder) =>
  readdirSync(folder, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && entry.name !== '.DS_Store')
    .map((entry) => join(entry.parentPath ?? entry.path, entry.name));

function hash(root, paths) {
  const sum = createHash('sha256');
  const relative = paths.map((path) => path.slice(root.length + 1)).sort();
  for (const path of relative) sum.update(`${path}\0`).update(readFileSync(join(root, path))).update('\0');
  return sum.digest('hex').slice(0, 12);
}

export function fingerprint(folder) {
  if (folder) return hash(resolve(folder), filesIn(resolve(folder)));
  const code = ['thief', 'runner', 'levels', 'shops'].flatMap((name) => filesIn(join(ROOT, name)));
  return hash(resolve(ROOT), code.filter((path) => path.endsWith('.mjs')));
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) console.log(fingerprint(process.argv[2]));
