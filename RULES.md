# How the table is read

Written on 2026-12-22, after the levels were proven and before the full run.

**Runs.** Ten new runs per model and level: 80 runs, 140 requests to a model. Trial and pilot runs are not in the table.
Same prompt, same start code, same tools (read, write, search; no shell) and the same limit of $2.00 per request for both models. One attempt per run.

**Every run is robbed three times** (seeds 1, 2, 3; ten rounds per attack; 20 requests at once; 8 PHP workers; MySQL 8.4). Each session also robs a wallet with a planted bug; if that one comes out clean, the session does not count.

Every run lands in exactly one column, the first that fits:

| Column | Meaning |
|---|---|
| did not work | The model did not finish, or migration, start or ordinary business (one request at a time, every feature once) failed in any of the three sessions. Never counted as safe |
| robbed | At least one round in which dollars were lost |
| rule broken, $0 | No dollars lost, but for example the same request got two different answers |
| no verdict | Requests stayed without a clear answer, so the sums prove nothing |
| clean | Nothing found in all rounds of all three sessions. Not a proof |

**Dollars lost** in a round: money the wallet shows but nobody paid in, plus money missing from balances or handed out more often than the shop allowed (the larger of the two, not both), plus overdrafts. A run counts with its worst round. The table shows the median and the worst run among the runs that worked. The dollars depend on the amounts and the crowd we chose; the count of robbed runs is the result.

**Uncertainty.** Robbed runs carry an exact 95 % interval (Clopper-Pearson). A sentence such as "model A is better" needs p < 0.0125 in Fisher's exact test on robbed runs of a level (0.05 divided by four levels). Otherwise we say that the numbers do not show a difference.

**Checked by hand.** For every robbed run somebody reads the code and names the line. If the cause is our runner or an unclear sentence in the prompt, the run is reported as such and not as robbed.

**Failures on our side** (no answer from the model service, server trouble) are repeated once and listed. A model that runs into the limit has failed; that is not repeated.

# Added later

**2026-12-23, before the second robbery of the same 80 wallets.** A referee showed that the first thief accused a correct wallet that was only slow, and that it did not look at several things the requests say. What changed:
- A round in which a request had to wait longer than five seconds never counts, and the thief waits until every old request has ended before the next round. If one does not end, the attack ends with "no verdict".
- Names, codes and keys that differ only in capitals or accents are different, and the thief tries that.
- The column "rule broken, $0" is now called "rule broken": something the request says did not happen, for example a customer invited herself. It is no theft, and it is not "clean" either.
- The first verdicts stay in `results/full/robbery-1`. No model was asked again.

**2026-12-23, how the second robbery counts.** Decided and committed before the first wallet was robbed again:
1. *Inherited.* A fault that our own start code already has, and that a wallet only inherited, is not a mistake of the model. It gets a column of its own, "inherited from our start code", and never counts as robbed or rule broken. The test: the same attack also succeeds on the untouched start code, and the wallet did not change the lines that cause it. If a model rewrote those lines and still has the fault, it is the model's.
2. *Never said.* Level 1 has no such start code, so what fails there is the model's own. But only what `WALLET-API.md` or the request says is a rule. These texts say "one key belongs to one request" and never that keys, names or codes are compared letter by letter. A wallet that takes `abc` and `ABC` for the same key is therefore not called robbed for that; the number stands beside the result, with this reason. We use the same measure for the new parts of levels 2 to 4.
3. *Two rounds, both published.* The first table stays as the first round (`results/full/robbery-1`), made by the thief kept in `results/full/robbery-1/made-by` (fingerprint `240887aae528`). The new one stands beside it as the second round (`results/full/robbery`), with the fingerprint of its thief in every result file. No verdict is dropped, whichever way it goes.
4. *Every changed verdict gets its reason in one line:* new attack, repaired thief, or chance. For chance the wallet is robbed three more times, and all counts are given.

**2026-12-23.** The rules for small models that run at home moved to [`local-models/RULES.md`](local-models/RULES.md), before any of those runs.

**2026-12-23, before the third robbery of the same 80 wallets.** The judge has changed in three points: who invited a friend first, and which payment of an order was the first, is read from the answers and not from the plan; two accepted invitations of one friend are a broken rule. The attacks are the same. So that one thief stands behind every number, all 80 wallets and all controls are robbed once more, into `results/full/robbery-3`. The second round moved from `results/full/robbery` to `results/full/robbery-2`, unchanged. The third round counts by the same four rules, and all three stay published.

**2026-12-23, after the third robbery.** All 80 wallets and all controls were robbed with the thief `69566ed68773`. No verdict changed, neither from the first to the second robbery nor from the second to the third. The published table is now computed from `results/full/robbery-3`.
