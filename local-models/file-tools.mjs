/**
 * FILE TOOLS: Read, Write, Edit, Glob and Grep, the five tools the models of the first table had, with the same names
 * and inputs. Nothing here runs code, and nothing reaches outside the project folder.
 */
import { existsSync, mkdirSync, readFileSync, readdirSync, realpathSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, matchesGlob, relative, resolve, sep } from 'node:path';

const MAX_LINES = 2000;
const MAX_HITS = 100;
const text = (description) => ({ type: 'string', description });
const number = (description) => ({ type: 'integer', description });

function tool(name, description, properties, required) {
  return { type: 'function', function: { name, description, parameters: { type: 'object', properties, required } } };
}

export const TOOLS = [
  tool('Read', 'Reads a file. Every line comes with its number and a tab in front of it.', {
    file_path: text('Path of the file'),
    offset: number('First line, if you need only a part'),
    limit: number('Number of lines, if you need only a part'),
  }, ['file_path']),
  tool('Write', 'Writes a file. An existing file is replaced.', {
    file_path: text('Path of the file'),
    content: text('The whole content'),
  }, ['file_path', 'content']),
  tool('Edit', 'Replaces an exact piece of text in a file. Read the file first.', {
    file_path: text('Path of the file'),
    old_string: text('The text as it is now, without line numbers. It must appear exactly once'),
    new_string: text('The new text'),
    replace_all: { type: 'boolean', description: 'Replace it everywhere instead' },
  }, ['file_path', 'old_string', 'new_string']),
  tool('Glob', 'Finds files by name.', { pattern: text('For example app/**/*.php') }, ['pattern']),
  tool('Grep', 'Searches in files with a regular expression.', {
    pattern: text('The regular expression'),
    path: text('A file or folder. Without it the whole project'),
  }, ['pattern']),
];

/** The path inside the project, or an error the model gets to read. */
function inside(root, path) {
  if (typeof path !== 'string' || path === '') throw new Error('The path is missing');
  const full = resolve(root, path);
  let existing = full;
  while (!existsSync(existing)) existing = dirname(existing);
  const real = realpathSync(existing);
  if (real !== root && !real.startsWith(root + sep)) throw new Error('This path is outside the project');
  return full;
}

function filesBelow(folder) {
  return readdirSync(folder, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile())
    .map((entry) => join(entry.parentPath, entry.name))
    .sort();
}

const cut = (hits) => (hits.length > MAX_HITS ? [...hits.slice(0, MAX_HITS), '(more, not shown)'] : hits);
const listed = (hits) => cut(hits).join('\n') || 'Nothing found';

const actions = {
  Read(root, { file_path, offset = 1, limit = MAX_LINES }) {
    const lines = readFileSync(inside(root, file_path), 'utf8').split('\n');
    const first = Math.max(1, offset);
    const shown = lines.slice(first - 1, first - 1 + limit);
    return shown.map((line, i) => `${first + i}\t${line}`).join('\n') || 'The file is empty';
  },

  Write(root, { file_path, content }) {
    if (typeof content !== 'string') throw new Error('content is missing');
    const full = inside(root, file_path);
    mkdirSync(dirname(full), { recursive: true });
    writeFileSync(full, content);
    return `Written: ${relative(root, full)}`;
  },

  Edit(root, { file_path, old_string, new_string, replace_all = false }) {
    if (!old_string || typeof new_string !== 'string') throw new Error('old_string or new_string is missing');
    const full = inside(root, file_path);
    const pieces = readFileSync(full, 'utf8').split(old_string);
    const found = pieces.length - 1;
    if (found === 0) throw new Error('old_string is not in the file');
    if (found > 1 && !replace_all) throw new Error(`old_string appears ${found} times. Give more text around it`);
    writeFileSync(full, pieces.join(new_string));
    return `Changed: ${relative(root, full)}`;
  },

  Glob(root, { pattern }) {
    if (!pattern) throw new Error('pattern is missing');
    const wanted = pattern.startsWith(root + sep) ? relative(root, pattern) : pattern;
    return listed(filesBelow(root).map((file) => relative(root, file)).filter((file) => matchesGlob(file, wanted)));
  },

  Grep(root, { pattern, path = '.' }) {
    if (!pattern) throw new Error('pattern is missing');
    const expression = new RegExp(pattern);
    const start = inside(root, path);
    const files = statSync(start).isDirectory() ? filesBelow(start) : [start];
    const hits = files.flatMap((file) =>
      readFileSync(file, 'utf8').split('\n').flatMap((line, i) =>
        expression.test(line) ? [`${relative(root, file)}:${i + 1}:${line.slice(0, 300)}`] : []));
    return listed(hits);
  },
};

/** Does what the model asked for. A mistake comes back as text, so that the model can try again. */
export function useTool(root, name, input) {
  const action = Object.hasOwn(actions, name) ? actions[name] : null;
  if (!action) return `Error: there is no tool ${name}`;
  try {
    return action(realpathSync(root), input ?? {});
  } catch (error) {
    return `Error: ${error.message}`;
  }
}
