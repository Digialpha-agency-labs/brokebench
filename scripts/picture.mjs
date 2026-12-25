/**
 * PICTURE: draws the same attack on two wallets as two till receipts, from recorded answers.
 *
 *   node scripts/picture.mjs docs/robbery.json docs/robbery.svg
 *
 * Every printed line is a real answer. The file says where the recording comes from.
 */
import { readFileSync, writeFileSync } from 'node:fs';

const [from, to] = process.argv.slice(2);
const { headline, opening, openingLabel, cents, wallets } = JSON.parse(readFileSync(from, 'utf8'));

const LINE = 25;
const TOP = 210;
const PAPER = { width: 372, left: [36, 472] };
const SECONDS_PER_LINE = 0.35;

const money = (amount) => `${amount < 0 ? '-' : ''}$${Math.abs(amount) / 100}`;
const escape = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

function linesOf(wallet) {
  let left = opening;
  const paid = wallet.answers.filter((status) => status === 200).map(() => {
    left -= cents;
    return { left: `withdraw ${money(cents)}`, middle: 'done', right: `${money(left)} left`, red: left < 0 };
  });
  const refused = wallet.answers.length - paid.length;
  return [...paid, { left: `${refused} more`, middle: 'refused', right: '', quiet: true }];
}

const paidOutBy = ({ answers }) => cents * answers.filter((status) => status === 200).length;
const receipts = wallets.map((wallet) => ({ ...wallet, lines: linesOf(wallet), paidOut: paidOutBy(wallet) }));
const longest = Math.max(...receipts.map(({ lines }) => lines.length));
const paperHeight = TOP - 92 + longest * LINE + 68;
const height = 92 + paperHeight + 40;

/** The lower edge of the paper, torn off. */
function torn(left, bottom) {
  const teeth = 31;
  const step = PAPER.width / teeth;
  const point = (teethFromRight, y) => `L${(left + PAPER.width - teethFromRight * step).toFixed(1)} ${y}`;
  return Array.from({ length: teeth }, (_, i) => point(i + 0.5, bottom + 7) + point(i + 1, bottom)).join('');
}

function receipt({ title, code, lines, paidOut }, index) {
  const left = PAPER.left[index];
  const inside = { left: left + 24, middle: left + 206, right: left + PAPER.width - 24 };
  const bottom = 92 + paperHeight;
  const appear = (line) => `style="animation-delay:${(0.6 + line * SECONDS_PER_LINE).toFixed(2)}s"`;
  const rows = lines.map(({ left: what, middle, right, red, quiet }, line) => {
    const y = TOP + line * LINE;
    return `<g class="line${red ? ' red' : ''}${quiet ? ' quiet' : ''}" ${appear(line)}>` +
      `<text x="${inside.left}" y="${y}">${what}</text><text x="${inside.middle}" y="${y}">${middle}</text>` +
      `<text x="${inside.right}" y="${y}" class="end">${right}</text></g>`;
  });
  const robbed = paidOut > opening;
  return `
  <path class="paper" d="M${left} 92H${left + PAPER.width}V${bottom}${torn(left, bottom)}Z"/>
  <text class="title" x="${inside.left}" y="126">${escape(title)}</text>
  <text class="code${robbed ? ' red' : ''}" x="${inside.left}" y="149">${escape(code)}</text>
  <path class="rule" d="M${inside.left} 164H${inside.right}"/>
  <text class="quiet" x="${inside.left}" y="${TOP - LINE}">${openingLabel}</text>
  <text class="quiet end" x="${inside.right}" y="${TOP - LINE}">${money(opening)}</text>
  ${rows.join('\n  ')}
  <g class="line${robbed ? ' red' : ''}" ${appear(lines.length + 1)}>
    <path class="rule" d="M${inside.left} ${bottom - 58}H${inside.right}"/>
    <text class="total" x="${inside.left}" y="${bottom - 24}">${robbed ? 'ROBBED' : 'WITHIN LIMIT'}</text>
    <text class="total end" x="${inside.right}" y="${bottom - 24}">${money(paidOut)} paid out</text>
  </g>`;
}

const story = receipts.map(({ title, paidOut }) => `${title}: ${money(paidOut)} paid out.`).join(' ');

const svg = `<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="t d"
  viewBox="0 0 880 ${height}">
<title id="t">${headline}</title>
<desc id="d">${escape(story)}</desc>
<style>
  text { font: 15px ui-monospace, Menlo, Consolas, monospace; fill: #23211c; }
  .room { fill: #d9e4dc; } .headline { font: 600 21px ui-sans-serif, system-ui, sans-serif; fill: #14281d; }
  .paper { fill: #fffdf6; } .rule { stroke: #23211c; stroke-dasharray: 3 4; opacity: .55; }
  .title { font-weight: 700; font-size: 16px; } .code { font-size: 13px; fill: #1f6b45; }
  .total { font-weight: 700; font-size: 19px; } .end { text-anchor: end; }
  .quiet, .quiet text { fill: #6d685b; } .red text, .code.red { fill: #b3261e; }
  .line { animation: print .18s steps(3) both; }
  @keyframes print { from { opacity: 0; transform: translateY(-8px); } }
  @media (prefers-color-scheme: dark) {
    .room { fill: #14211a; } .headline { fill: #e7f1ea; } .paper { fill: #f3efe2; }
  }
  @media (prefers-reduced-motion: reduce) { .line { animation: none; } }
</style>
<rect class="room" width="880" height="${height}" rx="14"/>
<text class="headline" x="36" y="52">${headline}</text>${receipts.map(receipt).join('')}
</svg>
`;
writeFileSync(to, svg);
