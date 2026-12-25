#!/bin/bash
# ROUND=robbery-3 rob.sh <folder with runs> <run id>... : robs saved runs in the box, results in <folder>/$ROUND.
#
# The box allows ten minutes, so the runs go in small sessions, PER_SESSION=1 at a time. What is robbed already is
# skipped, so it can be started again after a break. Every session also robs a planted bug; if that one comes out
# clean, the session does not count.
# sessions.log next to the results has one line per wallet with the verdicts of its three seeds, and one per session
# that did not count.
set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd)
FOLDER=${1:?folder}
shift
ROBBERY=$ROOT/$FOLDER/${ROUND:?which round, for example robbery-3}
PER_SESSION=${PER_SESSION:-1}
SESSIONS=$ROBBERY/sessions.log
mkdir -p "$ROBBERY"

todo=()
for id in "$@"; do
  [ -e "$ROBBERY/$id-seed3.json" ] || todo+=("$id")
done

note() { echo "$(date -u +%FT%TZ) $*" | tee -a "$SESSIONS"; }

rob_session() { # <run id>...
  local broken=0
  rm -rf "$ROOT/.box-out"
  while [ $broken -lt 8 ]; do
    LINES_OUT=30 "$ROOT/scripts/box.sh" . "node runner/rob-runs.mjs $FOLDER $*" > "$ROOT/.box-log" 2>&1
    code=$?
    case $code in
      3) sleep 120 ;; # the server is short of memory: wait as long as it takes
      2 | 255) # the connection broke
        note "connection broke, exit $code: $*"
        broken=$((broken + 1))
        sleep 120
        ;;
      *) break ;;
    esac
  done
  if [ $code = 0 ] && grep -q '"robbed"' "$ROOT/.box-out/zz-control-$1.json"; then
    mv "$ROOT"/.box-out/*.json "$ROBBERY/"
    for id in "$@"; do note "$(cd "$ROOT" && node scripts/note-wallet.mjs "$ROBBERY/$id"-seed?.json)"; done
  else
    note "session does not count, exit $code: $*"
    grep -v netlink "$ROOT/.box-log" | tail -5 | cut -c1-300
  fi
}

for ((i = 0; i < ${#todo[@]}; i += PER_SESSION)); do
  rob_session "${todo[@]:i:PER_SESSION}"
done
