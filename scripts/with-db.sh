#!/bin/bash
# with-db.sh <command...>
#
# Starts a fresh MySQL with its own folder and port, runs the command, then stops and deletes it.
# The command finds the database in DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD, as Laravel expects.
# Needs mysqld, php and ss in PATH. Your own MySQL is not touched.
set -u

FOLDER=$(mktemp -d "${DB_TMP:-/tmp}/brokebench-db.XXXXXX")
PORT=33390
while ss -ltn | grep -q ":$PORT "; do PORT=$((PORT + 1)); done
SERVER=

cleanup() {
  [ -n "$SERVER" ] && kill "$SERVER" 2> /dev/null && wait "$SERVER" 2> /dev/null
  rm -rf "$FOLDER"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

if ! mysqld --no-defaults --initialize-insecure --datadir="$FOLDER/data" > "$FOLDER/log" 2>&1; then
  tail -5 "$FOLDER/log" >&2
  exit 4
fi
mysqld --no-defaults --datadir="$FOLDER/data" --socket="$FOLDER/s" --pid-file="$FOLDER/pid" \
  --port=$PORT --bind-address=127.0.0.1 --mysqlx=OFF --skip-log-bin --max-connections=100 \
  --innodb-buffer-pool-size=128M --performance-schema=OFF >> "$FOLDER/log" 2>&1 &
SERVER=$!

create_database() {
  SOCKET=$FOLDER/s php -r '
    try {
      $db = new PDO("mysql:unix_socket=" . getenv("SOCKET"), "root", "");
      $db->exec("create database lab");
      $db->exec("create user lab@`%` identified by \"lab\"");
      $db->exec("grant all on *.* to lab@`%`");
    } catch (Throwable) {
      exit(1);
    }'
}
ready=
for _ in $(seq 60); do
  [ -S "$FOLDER/s" ] && create_database && ready=yes && break
  sleep 0.5
done
if [ -z "$ready" ]; then
  tail -5 "$FOLDER/log" >&2
  exit 4
fi

export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=$PORT DB_DATABASE=lab DB_USERNAME=lab DB_PASSWORD=lab
"$@"
