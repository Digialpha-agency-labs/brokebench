#!/bin/bash
# pull.sh <target folder> <run id>... : brings runs from the server. The raw event logs stay there.
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
. "$ROOT/local.env"
TARGET=$ROOT/${1:?target folder}
shift
mkdir -p "$TARGET"

ssh -n "$BOX_HOST" "sudo -n -u $MODEL_USER tar c -C $MODEL_HOME/brokebench/runs --exclude 'events*' $*" \
  | tar x --no-same-owner -C "$TARGET"
chmod -R u+rwX "$TARGET"

# A link written by a model could point anywhere on this machine.
if find "$TARGET" -type l | grep .; then
  echo "links in a run" >&2
  exit 1
fi
