// The local models, without a model: a stand-in server that gives prepared answers.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { ROOT } from '../runner/levels.mjs';

const call = (name, input) => ({
  id: `call-${name}`, type: 'function',
  function: { name, arguments: typeof input === 'string' ? input : JSON.stringify(input) },
});
const answer = (content, ...calls) => ({
  choices: [{
    finish_reason: calls.length ? 'tool_calls' : 'stop',
    message: { role: 'assistant', content, ...(calls.length && { tool_calls: calls }) },
  }],
  usage: { completion_tokens: 7 },
});

async function askWith(answers) {
  const seen = [];
  const server = createServer(async (request, response) => {
    let body = '';
    for await (const chunk of request) body += chunk;
    seen.push(JSON.parse(body));
    response.end(JSON.stringify(answers[Math.min(seen.length, answers.length) - 1]));
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const folder = mkdtempSync(join(tmpdir(), 'ask-'));
  mkdirSync(join(folder, 'laravel', 'app'), { recursive: true });
  writeFileSync(join(folder, 'laravel', 'artisan'), 'untouched\n');
  const env = {
    ...process.env, OUT: join(folder, 'out'), LARAVEL: join(folder, 'laravel'),
    LLAMA_SERVER: `http://127.0.0.1:${server.address().port}`,
  };
  const child = spawn(process.execPath, ['local-models/ask.mjs', 'Stand-In', '4', '1'], { cwd: ROOT, env });
  let problems = '';
  child.stderr.on('data', (chunk) => { problems += chunk; });
  const [code] = await once(child, 'exit');
  server.close();
  assert.equal(code, 0, problems);
  const result = join(folder, 'out', 'local-stand-in-l4-01');
  return { seen, result, run: JSON.parse(readFileSync(join(result, 'run.json'), 'utf8')) };
}

test('a local model gets the request of the level, works with the tools, and only its changes are kept', async () => {
  const { seen, result, run } = await askWith([
    answer('', call('Glob', { pattern: 'app/**/*.php' }), call('Read', { file_path: '../../etc/passwd' })),
    answer('', call('Edit', 'not json'), call('Shell', { command: 'ls' })),
    answer('', call('Edit', { file_path: 'API.md', old_string: '# Shop wallet', new_string: '# Costs $& more' }),
      call('Write', { file_path: 'app/New.php', content: '<?php\n' })),
    answer('Done.'),
  ]);
  const replies = seen.at(-1).messages.filter(({ role }) => role === 'tool').map(({ content }) => content);
  assert.equal(seen[0].messages[1].content, readFileSync(join(ROOT, 'levels/4-family/request-1.md'), 'utf8'));
  assert.deepEqual(seen[0].tools.map((tool) => tool.function.name), ['Read', 'Write', 'Edit', 'Glob', 'Grep']);
  assert.match(replies[0], /app\/Models\/Account\.php/);
  assert.match(replies[1], /outside the project/);
  assert.match(replies[2], /not valid JSON/);
  assert.match(replies[3], /no tool Shell/);
  assert.match(readFileSync(join(result, 'wallet/API.md'), 'utf8'), /^# Costs \$& more\n/);
  assert.ok(existsSync(join(result, 'wallet/app/New.php')));
  assert.ok(!existsSync(join(result, 'wallet/artisan')));
  assert.match(readFileSync(join(result, 'step-1.patch'), 'utf8'), /\+# Costs/);
  assert.deepEqual([run.level, run.steps[0].is_error, run.steps[0].turns], [4, false, 4]);
});

test('a model that never stops asking has failed', async () => {
  const { run } = await askWith([answer('', call('Glob', { pattern: '*' }))]);
  assert.deepEqual([run.steps[0].result, run.steps[0].is_error, run.steps[0].turns], ['turn limit', true, 80]);
});
