// node scripts/note-wallet.mjs <result>... : one line for the log, the wallet and what every file says.
import { basename } from 'node:path';
import { readJson } from './reading.mjs';

const parts = process.argv.slice(2).map((file) => {
  const { verdict, worstRoundCents = 0, roundsRobbed = 0, roundsPlayed = 0, timeouts = 0 } = readJson(file);
  const late = timeouts ? `, ${timeouts} timeouts` : '';
  return `${verdict} $${worstRoundCents / 100} ${roundsRobbed}/${roundsPlayed}${late}`;
});
console.log(`${basename(process.argv[2], '.json').replace(/-seed\d$/, '')}: ${parts.join(' | ')}`);
