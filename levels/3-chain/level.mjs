/**
 * LEVEL 3: four requests, one after the other. Each one is a new session that finds what the last one
 * left behind.
 */
import purchases from '../../shops/purchases.mjs';
import cancellations from './cancellations.mjs';
import coupons from './coupons.mjs';
import payouts from './payouts.mjs';
import referrals from './referrals.mjs';

export default {
  title: 'Four requests in a row',
  start: 'shops/cached-balance',
  control: 'cancel-no-lock',
  existing: [purchases],
  asked: [coupons, referrals, payouts, cancellations],
};
