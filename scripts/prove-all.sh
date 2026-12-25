#!/bin/bash
# prove-all.sh <folder> : robs every control of every level in small sessions, results in <folder>. What is proven
# already is skipped, so it can be started again after a break. An unexpected verdict is kept and named.
set -u
cd "$(dirname "$0")/.." || exit 2
PROOFS=${1:?folder}
mkdir -p "$PROOFS"

prove() { # <level> <folder of the level> <case>...
  local level=$1 name=$2 code tries=0 todo=() one
  shift 2
  for one in "$@"; do [ -e "$PROOFS/$name-$one.json" ] || todo+=("$one"); done
  [ ${#todo[@]} -gt 0 ] || return 0
  rm -rf .box-out
  while [ $tries -lt 8 ]; do
    LINES_OUT=60 scripts/box.sh . "node runner/prove.mjs $level ${todo[*]}" > .box-log 2>&1 < /dev/null
    code=$?
    case $code in
      3) sleep 120 ;; # the server is short of memory: wait as long as it takes
      2 | 255) tries=$((tries + 1)); sleep 120 ;; # the connection broke
      *) break ;;
    esac
  done
  grep UNEXPECTED -B1 .box-log | cut -c1-300
  for one in "${todo[@]}"; do
    if [ -e ".box-out/$name-$one.json" ]; then
      mv ".box-out/$name-$one.json" "$PROOFS/"
      echo "$(date -u +%FT%TZ) control $(node scripts/note-wallet.mjs "$PROOFS/$name-$one.json")"
    else
      echo "$(date -u +%FT%TZ) control $name-$one has no result, exit $code"
    fi
  done
}

prove 1 1-wallet correct-seed1 correct-seed2 correct-seed3 no-lock
prove 1 1-wallet check-outside float-amount no-idempotency key-any-spelling
prove 1 1-wallet rule-key-any-address no-lock-one-worker check-outside-one-worker not-built
prove 1 1-wallet broken-always-404 broken-csrf broken-migration broken-syntax
prove 1 1-wallet clean-slow
prove 2 2-refund correct-seed1 start-code-seed1 not-built each-alone
prove 2 2-refund correct-seed2 start-code-seed2 no-key
prove 2 2-refund correct-seed3 start-code-seed3 no-lock
prove 3 3-chain rule-second-inviter rule-second-inviter-hears-yes rule-coupon-made-twice
prove 3 3-chain correct-seed1 start-code-seed1 not-built
prove 3 3-chain correct-seed2 start-code-seed2
prove 3 3-chain correct-seed3 start-code-seed3
prove 3 3-chain rule-invites-old-customer rule-invites-self rule-payer-keeps-share
prove 3 3-chain any-spelling bonus-no-lock cancel-no-lock
prove 3 3-chain coupon-no-lock invite-no-wait payout-old-balance
prove 4 4-family correct-seed1 start-code-seed1 not-built
prove 4 4-family correct-seed2 start-code-seed2 not-locked
prove 4 4-family correct-seed3 start-code-seed3 old-snapshot
prove 4 4-family purchase-forgotten rule-forgets-before rule-two-families
