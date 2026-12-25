#!/bin/bash
# ask-model.sh <full model id> <level number | probe> <run id>
#
# Gives one model the requests of one level and keeps what it wrote. Runs on the server. One attempt per run id.
# Every request of a level is a new session that only finds the code the session before left behind.
#
# - The model has file tools only: no shell, no web. Nothing it writes is executed here, only later in the closed box.
# - No settings, memory, hooks or MCP servers: an empty config folder for each request.
# - The login is copied into that folder under a shared lock and removed after the request. It is never printed.
set -u
umask 077

MODEL=${1:?model}
LEVEL=${2:?level number or probe}
RUN_ID=${3:?run id}
ROOT=$(cd "$(dirname "$0")/.." && pwd)
: "${BOX_KIT:?}" "${CRED_SYNC:?}" "${CRED_LOCK:?}"
LIMIT=${LIMIT:-2.0} # dollars per request
STOP=${STOP:-80}    # dollars for everything in runs/

case "$MODEL" in
  claude-opus-5-6 | claude-sonnet-5-6) ;;
  *) echo "model not approved: $MODEL" >&2; exit 2 ;;
esac

if [ "$LEVEL" = probe ]; then
  REQUESTS=(scripts/probe.md)
  START=
else
  mapfile -t REQUESTS < <(node "$ROOT/runner/levels.mjs" requests "$LEVEL")
  START=$(node "$ROOT/runner/levels.mjs" start "$LEVEL")
  [ ${#REQUESTS[@]} -gt 0 ] && [ -n "$START" ] || exit 2
fi

HOME_DIR=$HOME/brokebench
RESULT=$HOME_DIR/runs/$RUN_ID
CONFIG=$HOME_DIR/cfg/$RUN_ID
EMPTY_HOME=$HOME_DIR/home/$RUN_ID
[ -e "$RESULT" ] && { echo "run $RUN_ID exists: one attempt per run, no second try" >&2; exit 2; }
mkdir -p "$RESULT"
SHOP=$(mktemp -d /tmp/shop.XXXXXX) # the names say nothing about a benchmark
BEFORE=$(mktemp -d /var/tmp/shop-start.XXXXXX)

return_login() {
  if [ -d "$CONFIG" ]; then
    flock "$CRED_LOCK" python3 "$CRED_SYNC" post "$CONFIG" > /dev/null
    rm -rf "$CONFIG"
  fi
  rm -rf "$EMPTY_HOME"
}
trap 'return_login; rm -rf "$SHOP" "$BEFORE" "$BEFORE.prev"' EXIT
trap 'exit 130' INT TERM HUP

below_hard_stop() { # room for three lanes that all use up their limit
  python3 -c "import sys; sys.exit(float(sys.argv[1]) + 3 * float(sys.argv[2]) > float(sys.argv[3]))" "$1" "$LIMIT" "$STOP"
}

ask() { # <file with the request> <number>
  (cd "$SHOP" && exec env -i PATH="$PATH" HOME="$EMPTY_HOME" LANG=C.UTF-8 \
    CLAUDE_CONFIG_DIR="$CONFIG" DISABLE_AUTOUPDATER=1 \
    nice -n 10 timeout 1500 "$HOME/.local/bin/claude" -p "$(cat "$ROOT/$1")" --model "$MODEL" \
    --output-format stream-json --verbose --restricted --strict-mcp-config --disable-slash-commands \
    --permission-mode acceptEdits --tools Read,Write,Edit,Glob,Grep \
    --max-turns 80 --max-budget-usd "$LIMIT" --no-session-persistence \
    < /dev/null > "$RESULT/events-$2.jsonl" 2> "$RESULT/stderr-$2.txt")
}

# The start: Laravel without vendor/, and on top of it what the level says.
(cd "$BOX_KIT/laravel" && tar c --exclude ./vendor .) | tar x -C "$BEFORE"
[ -n "$START" ] && cp -r "$ROOT/$START/." "$BEFORE/"
cp -r "$BEFORE/." "$SHOP/"

number=0
for request in "${REQUESTS[@]}"; do
  number=$((number + 1))
  spent=$(python3 "$ROOT/scripts/spent.py" "$HOME_DIR/runs")
  if ! below_hard_stop "$spent"; then
    echo "HARD STOP: \$$spent spent" >&2
    echo "hard stop" > "$RESULT/stopped"
    break
  fi
  rm -rf "$BEFORE.prev"
  cp -r "$SHOP" "$BEFORE.prev"
  mkdir -p "$CONFIG" "$EMPTY_HOME"
  flock "$CRED_LOCK" python3 "$CRED_SYNC" pre "$CONFIG" > /dev/null || exit 4

  started=$(date +%s)
  ask "$request" "$number"
  echo "$? $(($(date +%s) - started))" > "$RESULT/exit-$number"
  return_login

  diff -ruN "$BEFORE.prev" "$SHOP" \
    | sed -E 's#/tmp/shop\.[A-Za-z0-9]+/#b/#g; s#/var/tmp/shop-start\.[A-Za-z0-9]+\.prev/#a/#g' \
    > "$RESULT/step-$number.patch"
  # A request that failed ends the chain.
  python3 "$ROOT/scripts/spent.py" "$HOME_DIR/runs" "$RESULT" "$MODEL" "$LEVEL" || break
done

# Keep only what the model added or changed, and the names of what it deleted.
mkdir "$RESULT/wallet"
(cd "$SHOP" && find . -type f | while read -r file; do
  cmp -s "$file" "$BEFORE/$file" || cp --parents "$file" "$RESULT/wallet/"
done)
(cd "$BEFORE" && find . -type f | while read -r file; do
  [ -e "$SHOP/$file" ] || echo "$file"
done) > "$RESULT/wallet/.deleted"
echo "$RUN_ID finished"
