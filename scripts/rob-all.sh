#!/bin/bash
# rob-all.sh <round> : one thief for everything, for example rob-all.sh robbery-3. Robs the start code (60 wallets were
# built on it), every control, and the 80 wallets of the table. Can be started again after a break: what is robbed
# already is skipped. Prints ALLDONE only when nothing is missing.
set -u
cd "$(dirname "$0")/.." || exit 2
export ROUND=${1:?round, for example robbery-3}
FULL=results/full
PROOFS=results/levels-proof-${ROUND#robbery-}
START=$FULL/$ROUND/start-code
AFTER_EACH=${AFTER_EACH:-true} # a command after every small step, for example one that saves the results

# Only one thief per round. The first start writes it down.
thief=$(node runner/fingerprint.mjs)
mkdir -p "$FULL/$ROUND"
[ -e "$FULL/$ROUND/thief" ] || echo "$thief" > "$FULL/$ROUND/thief"
[ "$(cat "$FULL/$ROUND/thief")" = "$thief" ] || { echo "$ROUND belongs to another thief, this one is $thief"; exit 2; }

rob_start_code() {
  [ -e "$START/shop-seed1.json" ] && [ -e "$START/ledger-seed1.json" ] && return
  rm -rf .box-out
  scripts/box.sh . "
    run='scripts/with-db.sh node runner/run.mjs --existing-only --seed 1'
    \$run --level 2 --label shop-seed1 --start $FULL/start/shops/cached-balance
    \$run --level 4 --label ledger-seed1 --start $FULL/start/shops/ledger
    true" > .box-log 2>&1
  mkdir -p "$START" && mv .box-out/*.json "$START/" && echo "start code robbed"
}

missing() {
  local id seed proven count=0
  for id in $(ls $FULL | grep '^full-'); do
    for seed in 1 2 3; do [ -e "$FULL/$ROUND/$id-seed$seed.json" ] || count=$((count + 1)); done
  done
  [ -e "$START/ledger-seed1.json" ] || count=$((count + 1))
  proven=$(ls "$PROOFS" | wc -l)
  echo $((count + (proven < 58 ? 58 - proven : 0)))
}

for pass in 1 2 3; do
  rob_start_code
  if [ "$pass" = 1 ]; then # one wallet of each model first, to see that everything lands in the right place
    PER_SESSION=2 scripts/rob.sh $FULL full-opus-l1-01 full-sonnet-l1-01
    $AFTER_EACH
  fi
  scripts/prove-all.sh "$PROOFS"
  $AFTER_EACH
  for round in 01 02 03 04 05 06 07 08 09 10; do
    for level in 1 2 4; do
      PER_SESSION=2 scripts/rob.sh $FULL "full-opus-l$level-$round" "full-sonnet-l$level-$round"
    done
    scripts/rob.sh $FULL "full-opus-l3-$round" "full-sonnet-l3-$round"
    $AFTER_EACH
  done
  [ "$(missing)" = 0 ] && break
done
if [ "$(missing)" != 0 ]; then echo "NOT COMPLETE, $(missing) results missing: start it again"; exit 1; fi
echo ALLDONE
