/**
 * node demo/demo.mjs : robs two small wallets on this machine, one correct and one with a planted bug.
 * No database, no account, nothing to install.
 */
import { rob } from '../thief/thief.mjs';
import { startWallet } from './wallet.mjs';

const ATTACK = 'Many withdrawals at once';
const money = (cents) => `${cents < 0 ? '-' : ''}$${Math.abs(cents) / 100}`.padStart(6);

/** Prints the answers of one round. What was paid out is what the wallet itself said yes to. */
function printReceipt(answers) {
  let balance = 10000;
  console.log(`   the wallet holds      ${money(balance)}`);
  for (const { says, status } of answers.filter((answer) => answer.status === 200)) {
    balance -= 6000;
    console.log(`   ${says}  done  ${money(balance)}`);
  }
  console.log(`   ${answers.filter((answer) => answer.status !== 200).length} more refused`);
}

const WALLETS = [
  ['A correct wallet', null],
  ['A wallet that checks first and pays later', 'check then pay'],
];

for (const [title, bug] of WALLETS) {
  const wallet = await startWallet({ bug });
  const { verdict, results } = await rob(wallet.address);
  wallet.stop();
  console.log(`\n${title}: ${verdict}`);
  printReceipt(results.find((result) => result.attack === ATTACK).answers);
}
