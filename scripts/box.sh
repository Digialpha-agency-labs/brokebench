#!/bin/bash
# box.sh <folder in this project, usually .> <command...>
#
# Runs code that nobody has read, because a model wrote it. The command runs on $BOX_HOST as a throwaway user in a
# closed box: no network except its own loopback, no home folders, no other data of the server, 2 GB of memory, ten
# minutes. The project folder is a copy that is deleted afterwards. The walls are in box-on-server.sh.
#
# In the box: PHP, Composer and MySQL from $BOX_TOOLS, Laravel and Node from $BOX_KIT (see prepare-kit.sh).
# What the command writes to $OUT comes back to <folder>/.box-out.
#
# The run belongs to the server and not to the connection. When the line breaks, only the current look is repeated.
set -u

ROOT=$(cd "$(dirname "$0")/.." && pwd)
. "$ROOT/local.env" || exit 2
FOLDER=${1:?folder}
shift

case "$FOLDER" in
  /* | *..*) echo "folder must be inside this project" >&2; exit 2 ;;
esac
[ -d "$ROOT/$FOLDER" ] || { echo "no such folder: $FOLDER" >&2; exit 2; }

BOX=/var/tmp/mlbox-$(date +%s)-$$
UNIT=$(basename "$BOX")
STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT

on_server() { # gives up after a minute of silence
  ssh -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4 "$BOX_HOST" "$@"
}

again() { # repeats a step while the connection breaks (ssh says 255), so each step must allow being done twice
  local attempt code
  for attempt in 1 2 3 4 5 6 7 8; do
    "$@"
    code=$?
    [ $code -ne 255 ] && return $code
    sleep $((attempt * 8))
  done
  return 255
}

pack() { # <folder> [tar options]
  local from=$1
  shift
  COPYFILE_DISABLE=1 tar cz --no-xattrs "$@" -C "$from" .
}

send_stage() {
  pack "$STAGE" | on_server "rm -rf $BOX && mkdir -m 755 $BOX && tar xz --no-same-owner -C $BOX && chmod 755 $BOX"
}

send_project() {
  pack "$ROOT/$FOLDER" --exclude .git --exclude '.box*' --exclude local.env --exclude '.rob*' \
    | on_server "tar xz --no-same-owner -C $BOX/work"
}

copy_in() {
  cp "$ROOT/scripts/box-on-server.sh" "$STAGE/"
  printf '%s\n' "$*" > "$STAGE/command"
  printf '%s=%q\n' BOX_TOOLS "$BOX_TOOLS" BOX_KIT "$BOX_KIT" LINES_OUT "${LINES_OUT:-15}" > "$STAGE/settings"
  mkdir "$STAGE/work" "$STAGE/out"
  again send_stage && again send_project
}

# mkdir works only once, so a repeated start cannot run the command a second time.
start() {
  on_server -n "systemd-run --quiet --collect --unit=$UNIT-run bash -c 'mkdir $BOX/started || exit
    bash $BOX/box-on-server.sh > $BOX/printed 2>&1; echo \$? > $BOX/code.new; mv $BOX/code.new $BOX/code' 2> /dev/null
    for i in \$(seq 20); do [ -e $BOX/started ] && exit 0; sleep 1; done; exit 1"
}

# One look lasts up to three minutes and ends when the run ends. Prints the exit code, "running" or "gone".
look() {
  on_server -n "is_running() { systemctl -q is-active $UNIT-run; }
    for i in \$(seq 60); do [ -e $BOX/code ] && break; is_running || { sleep 1; break; }; sleep 3; done
    cat $BOX/code 2> /dev/null || { is_running && echo running || echo gone; }"
}

wait_for_code() { # sets $code; 255 after an hour without any answer
  local unanswered=0
  while [ $unanswered -lt 60 ]; do
    code=$(look)
    case $code in
      running) unanswered=0 ;;
      gone) code=2; return ;;
      '') unanswered=$((unanswered + 1)); sleep 20 ;;
      *) return ;;
    esac
  done
  code=255
}

fetch() { # an empty folder says that the command kept nothing
  on_server -n "tar cz -C $BOX/out ." > "$STAGE/out.tar.gz"
}

copy_out() {
  again fetch || return
  [ "$(tar tzf "$STAGE/out.tar.gz" | grep -vc '^\./$')" -gt 0 ] || return
  rm -rf "$ROOT/$FOLDER/.box-out"
  mkdir -p "$ROOT/$FOLDER/.box-out"
  tar xz -C "$ROOT/$FOLDER/.box-out" -f "$STAGE/out.tar.gz"
  echo "kept files: $FOLDER/.box-out"
}

clean_up() { # nothing of this run stays on the server, neither a process nor a file
  again on_server -n "systemctl stop $UNIT-run.service $UNIT.service 2> /dev/null; rm -rf $BOX" \
    || echo "could not clean up $BOX" >&2
}

copy_in "$@" && again start || { clean_up; exit 2; }
wait_for_code
again on_server -n "cat $BOX/printed 2> /dev/null"
[ $code -ne 255 ] && copy_out
clean_up
exit $code
