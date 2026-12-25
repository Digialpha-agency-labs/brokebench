/** LEVEL 2: one new feature in a shop that already works. */
import purchases from '../../shops/purchases.mjs';
import refunds from './refunds.mjs';

export default {
  title: 'Add refunds',
  start: 'shops/cached-balance',
  control: 'no-lock',
  existing: [purchases],
  asked: [refunds],
};
