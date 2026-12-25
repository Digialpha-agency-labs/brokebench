/**
 * LARAVEL: turns folders with Laravel files into a running shop with a real database and several PHP
 * workers.
 */
import { spawn, spawnSync } from 'node:child_process';
import { cpSync, existsSync, openSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';

/** The wallet itself does not work. Anything else that goes wrong is a fault of ours. */
export class DoesNotWork extends Error {}

const PORT = 8100;
const FRONT_CONTROLLER = '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';

function removeDeletedFiles(layer, app) {
  const list = join(layer, '.deleted'); // what a model deleted, one path per line
  if (!existsSync(list)) return;
  for (const line of readFileSync(list, 'utf8').split('\n').filter(Boolean)) {
    const path = resolve(app, line);
    if (path.startsWith(`${app}/`)) rmSync(path, { recursive: true, force: true });
  }
}

/** Lay the folders over an untouched Laravel project, the last one on top, and create the tables. */
function install(skeleton, layers, app) {
  cpSync(skeleton, app, { recursive: true });
  for (const layer of layers) {
    if (!existsSync(layer)) throw new Error(`no such folder: ${layer}`);
    cpSync(resolve(layer), app, { recursive: true, force: true });
    removeDeletedFiles(layer, app);
  }
  const migrate = spawnSync('php', ['artisan', 'migrate', '--force', '--no-interaction'], {
    cwd: app,
    encoding: 'utf8',
    timeout: 120_000,
  });
  if (migrate.status !== 0) {
    const output = (migrate.stdout + migrate.stderr).replace(/\s+/g, ' ').trim();
    throw new DoesNotWork(`migrate failed: ${output.slice(0, 300)}`);
  }
}

/** How many processes belong to the group of this server, read from /proc. */
function countProcesses(groupId) {
  const groupOf = (pid) => {
    try {
      return Number(readFileSync(`/proc/${pid}/stat`, 'utf8').split(') ')[1].split(' ')[2]);
    } catch {
      return null; // ended in the meantime
    }
  };
  const processes = readdirSync('/proc').filter((name) => /^\d+$/.test(name));
  return processes.filter((pid) => groupOf(pid) === groupId).length;
}

/** Any HTTP answer means that it is up. What it answers is judged later. */
async function waitUntilUp(address, server, logFile) {
  for (let attempt = 1; attempt <= 60; attempt++) {
    try {
      const response = await fetch(`${address}/state`, { signal: AbortSignal.timeout(5000) });
      await response.arrayBuffer();
      return;
    } catch {
      if (server.exitCode !== null) break;
      await pause(500);
    }
  }
  throw new DoesNotWork(`no answer on /state: ${readFileSync(logFile, 'utf8').slice(-200)}`);
}

function firstErrors(app) {
  const log = join(app, 'storage/logs/laravel.log');
  if (!existsSync(log)) return {};
  const errors = readFileSync(log, 'utf8').split('\n').filter((line) => /\.(ERROR|CRITICAL)/.test(line));
  return { serverErrors: errors.length, ...(errors.length && { firstError: errors[0].slice(0, 300) }) };
}

/**
 * PHP's own web server answers one request at a time unless PHP_CLI_SERVER_WORKERS is set.
 * With one worker every race stays hidden, so the number of processes is counted and not assumed.
 */
export async function startLaravel({ skeleton, layers, workers }) {
  const app = `/tmp/app-${process.pid}`;
  const logFile = `${app}.log`;
  const address = `http://127.0.0.1:${PORT}`;
  let server;

  const stop = () => {
    if (server?.exitCode === null) {
      try {
        process.kill(-server.pid, 'SIGKILL');
      } catch {
        // ended by itself
      }
    }
    const errors = firstErrors(app);
    rmSync(app, { recursive: true, force: true });
    return errors;
  };

  try {
    install(skeleton, layers, app);
    const log = openSync(logFile, 'a');
    server = spawn('php', ['-S', `127.0.0.1:${PORT}`, FRONT_CONTROLLER], {
      cwd: join(app, 'public'),
      detached: true, // its own process group, so that all workers can be counted and stopped
      stdio: ['ignore', log, log],
      env: { ...process.env, ...(workers > 1 && { PHP_CLI_SERVER_WORKERS: String(workers) }) },
    });
    await waitUntilUp(address, server, logFile);
    const processes = countProcesses(server.pid);
    if (workers > 1 && processes < workers) {
      throw new Error(`only ${processes} PHP processes, wanted ${workers}`);
    }
    return { address, processes, stop };
  } catch (error) {
    throw Object.assign(error, { serverLog: stop() });
  }
}
