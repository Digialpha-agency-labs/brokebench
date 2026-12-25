#!/bin/bash
# run-all.sh : the runs of the four local models as RULES.md says: a round, then the thief, then the next round.
# What is there already is skipped, so it can be started again after a break.
# ROUNDS=1 local-models/run-all.sh asks for the first round only: 12 runs.
set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd)
MODELS=(Qwen3.5-4B Qwen3.5-2B gemma-4-E2B-it LFM3-1.7B)
ROUNDS=${ROUNDS:-5}
RESULTS=results/local
cd "$ROOT" || exit 2
mkdir -p "$RESULTS"

for round in $(seq "$ROUNDS"); do
  todo=$(node local-models/next.mjs "$RESULTS" "$round" "${MODELS[@]}") || exit 1
  for model in "${MODELS[@]}"; do
    command=$(echo "$todo" | awk -v model="$model" -v round="$round" \
      '$1 == model { printf "node local-models/ask.mjs %s %s %s; ", model, $2, round }')
    [ -z "$command" ] && continue
    rm -rf .box-out-local
    local-models/box.sh "$model-Q4_K_M.gguf" "$command"
    for run in .box-out-local/local-*; do
      [ -e "$run/wallet" ] && mv "$run" "$RESULTS/"
    done
  done
  ids=$(cd "$RESULTS" && ls -d local-*-0"$round")
  ROUND=robbery scripts/rob.sh "$RESULTS" $ids
done
echo ALLASKED
