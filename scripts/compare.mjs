// node scripts/compare.mjs [older] [newer] : the 80 verdicts of two rounds, with what caused the newer one.
// Without arguments: robbery-2 and robbery-3, the published table against the round before it.
import { execFileSync } from 'node:child_process';

function verdicts(robbery) {
  const command = ['scripts/table.mjs', 'results/full', robbery, 'every-run'];
  const lines = execFileSync('node', command, { encoding: 'utf8' }).split('\n');
  const found = lines.map((line) => line.match(/^(full-\S+): (.+?) (\$\S+) ?(.*)$/)).filter(Boolean);
  return new Map(found.map(([, id, column, dollars, why]) => [id, { column, dollars, why }]));
}

const [older = 'robbery-2', newer = 'robbery-3'] = process.argv.slice(2);
const [first, second] = [older, newer].map(verdicts);
const pairs = [...second].filter(([, now]) => now.column !== 'not robbed yet');
const changed = pairs.filter(([id, now]) => now.column !== first.get(id).column);
for (const [id, now] of changed) {
  const { column, dollars } = first.get(id);
  console.log(`${id}: ${column} ${dollars} -> ${now.column} ${now.dollars} ${now.why}`);
}
console.log(`${pairs.length} robbed in ${older} and ${newer}, ${changed.length} verdicts changed`);
