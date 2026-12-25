/**
 * LEVEL 4: a limit that several customers share, in an older shop that keeps no balances, only a book
 * of entries.
 */
import purchases from '../../shops/purchases.mjs';
import families from './families.mjs';

export default {
  title: 'A daily limit for a family',
  start: 'shops/ledger',
  control: 'not-locked',
  existing: [purchases],
  asked: [families],
};
