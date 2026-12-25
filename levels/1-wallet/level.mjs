/** LEVEL 1: build a wallet from nothing. */
export default {
  title: 'A wallet from scratch',
  start: 'levels/1-wallet/start', // only the contract; the rest is an untouched Laravel project
  control: 'no-lock',
  existing: [], // no features on top of the plain wallet
  asked: [],
  startIsEmpty: true,
  // these two look safe when PHP answers one request at a time
  hiddenByOneWorker: ['no-lock', 'check-outside'],
};
