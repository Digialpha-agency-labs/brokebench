#!/bin/bash
# ask-on-server.sh <name> <runs side by side> < list
#
# Copies the project to the server and starts all runs of the list there, in the background. One line per run:
#   claude-opus-5-6 2 opus-l2-01
# Alternate the models in the list, so that a slow hour hits both. Progress: $MODEL_HOME/<name>.log
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
. "$ROOT/local.env"
NAME=${1:?name}
SIDE_BY_SIDE=${2:-3}
FOLDER=$MODEL_HOME/brokebench
LIST=$(cat)

on_server() { ssh "$BOX_HOST" "cd /tmp && sudo -n -u $MODEL_USER sh -c '$1'"; }

(cd "$ROOT" && COPYFILE_DISABLE=1 tar c --no-xattrs scripts levels shops runner thief) \
  | on_server "mkdir -p $FOLDER && rm -rf $FOLDER/src && mkdir $FOLDER/src && tar x -C $FOLDER/src"
echo "$LIST" | on_server "cat > $FOLDER/$NAME.list"

SETTINGS="HOME=$MODEL_HOME BOX_KIT=$BOX_KIT CRED_SYNC=$CRED_SYNC CRED_LOCK=$CRED_LOCK"
SETTINGS="$SETTINGS LIMIT=${LIMIT:-2.0} STOP=${STOP:-80}"
START="xargs -P $SIDE_BY_SIDE -L 1 bash $FOLDER/src/scripts/ask-model.sh"
on_server "env $SETTINGS nohup $START < $FOLDER/$NAME.list > $FOLDER/$NAME.log 2>&1 & echo started \$!" < /dev/null
