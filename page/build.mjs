/**
 * BUILD: node page/build.mjs writes docs/index.html and docs/fa/index.html, one file each, without network.
 * The code comes from the saved wallet and the numbers from the table in the README, so that nothing is typed twice.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { en, fa } from './words.mjs';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');
const escape = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** Without this a narrow screen breaks the line inside of an arrow. */
const keepArrows = (code) => code.replaceAll('-&gt;', '<i class="arrow">-&gt;</i>');

const WALLET = 'results/full/full-sonnet-l4-05/wallet/app/Models/Account.php';
const BLOCKS = { // first and last line in the file
  start: [28, 29], check: [30, 32], comment: [34, 35], lock: [36, 36], now: [38, 39], limit: [40, 42], write: [44, 45],
};

function codeBlocks() {
  const lines = read(WALLET).split('\n');
  return Object.entries(BLOCKS).map(([name, [first, last]]) => {
    const shown = lines.slice(first - 1, last).map((line, i) =>
      `<span data-line="${first + i}">${keepArrows(escape(line.replace(/^ {4}/, '')))}</span>`);
    return `<div class="block" data-block="${name}">${shown.join('')}</div>`;
  }).join('');
}

/** The rows of the README's table. The third column reads "1 (0 to 45 %)". */
function tableRows() {
  const rows = read('README.md').split('\n').filter((line) => /^\|.*\| claude-/.test(line));
  return rows.map((row) => {
    const cells = row.replaceAll('*', '').split('|').map((cell) => cell.trim());
    const [, , model, robbed, inherited, failed, loss, cost] = cells;
    const [, hits, low, high] = /^(\d+) \((\d+) to (\d+) %\)$/.exec(robbed);
    return { model, hits, low, high, inherited, failed, loss, cost };
  });
}

/** On a phone every row becomes a block of its own, so every cell carries the name of its column. */
function table({ columns, levels, range, digits }) {
  const head = columns.map((column) => `<th scope="col">${column}</th>`).join('');
  const body = tableRows().map(({ model, hits, low, high, ...row }, i) => {
    const level = levels[Math.floor(i / 2)];
    const rest = [row.inherited, row.failed, row.loss, row.cost].map(digits);
    const values = [model, digits(hits), range(digits(low), digits(high)), ...rest];
    const cells = values.map((value, n) => `<td data-column="${columns[n + 1]}"><bdi>${value}</bdi></td>`);
    return `<tr${hits === '0' ? '' : ' class="robbed-row"'}>` +
      `<th scope="row"${i % 2 ? ' class="again"' : ''}>${level}</th>${cells.join('')}</tr>`;
  });
  return `<table><thead><tr>${head}</tr></thead><tbody>${body.join('')}</tbody></table>`;
}

/** The two recorded attacks as till receipts. Every line is a real answer, see docs/robbery.json. */
function receipts({ receipt, money }) {
  const { opening, cents, wallets } = JSON.parse(read('docs/robbery.json'));
  const line = (what, middle, amount, kind = '') =>
    `<li class="${kind}"><span>${what}</span><span>${middle}</span><bdi>${amount}</bdi></li>`;
  return wallets.map(({ answers }, i) => {
    const paid = answers.filter((status) => status === 200).length;
    const lines = Array.from({ length: paid }, (_, n) => {
      const left = (opening - (n + 1) * cents) / 100;
      return line(receipt.withdrawal(money(cents / 100)), receipt.done, receipt.left(money(left)), left < 0 ? 'red' : '');
    });
    const total = (paid * cents) / 100;
    const robbed = paid * cents > opening;
    return `<article class="paper receipt${robbed ? ' robbed-receipt' : ''}"><h3>${receipt.titles[i]}</h3>` +
      `<p>${receipt.orders[i]}</p><ol>${line(receipt.opening, '', money(opening / 100), 'faded')}${lines.join('')}` +
      `${line(receipt.more(answers.length - paid), receipt.refused, '', 'faded')}</ol>` +
      `<p class="total"><b>${robbed ? receipt.robbed : receipt.within}</b><b>${receipt.paidOut(money(total))}</b></p></article>`;
  }).join('');
}

const list = (items) => `<ul>${items.map((item) => `<li>${item}</li>`).join('')}</ul>`;

function page(words) {
  const { move, moveBack, play, pause, status, steps, numbers, money } = words;
  const forTheScene = { move, moveBack, play, pause, status, steps, numbers };
  const parts = {
    ...words,
    style: read('page/style.css'),
    script: read('page/scene.js'),
    code: codeBlocks(),
    receipts: receipts(words),
    eighty: money(80),
    table: table(words),
    reading: words.reading.map((text) => `<p>${text}</p>`).join('\n'),
    results: list(words.results),
    limits: list(words.limits),
    words: JSON.stringify({ ...forTheScene, money: money('#') }).replace(/</g, '\\u003c'),
  };
  return read('page/page.html').replace(/\{\{(\w+)\}\}/g, (_, name) => {
    if (parts[name] === undefined) throw new Error(`The page has no text for ${name}`);
    return parts[name];
  });
}

mkdirSync(new URL('../docs/fa/', import.meta.url), { recursive: true });
writeFileSync(new URL('../docs/index.html', import.meta.url), page(en));
writeFileSync(new URL('../docs/fa/index.html', import.meta.url), page(fa));
