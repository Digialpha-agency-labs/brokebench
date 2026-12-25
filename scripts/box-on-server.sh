#!/bin/bash
# box-on-server.sh : the part of box.sh that runs on the server. box.sh copies it into the folder of this run,
# next to
#   settings   where the tools are, and how many lines of output to show
#   command    what to run, as a script
#   work/      a copy of the project
#   out/       what the command writes to $OUT
#
# Exit code 3: the server is short of memory, try again later. Otherwise the exit code of the command.
set -u
BOX=$(cd "$(dirname "$0")" && pwd)
. "$BOX/settings"
LOCK=/var/tmp/mlbox.lock # one box at a time
LEAST_MB=4000

free=$(awk '/MemAvailable/ { print int($2 / 1024) }' /proc/meminfo)
if [ "$free" -lt $LEAST_MB ]; then
  echo "REFUSED: $free MB free on the server"
  exit 3
fi

chmod -R a+rX "$BOX/work" "$BOX/command"
chmod 1777 "$BOX/out"

# What the command may see, and nothing else
HIDDEN='-/srv -/opt -/root -/run/postgresql -/run/dbus -/run/docker.sock -/dev/shm -/var/lib -/var/log -/mnt'
READ_ONLY="$BOX_TOOLS:/tools $BOX_KIT:/kit $BOX/work:/src $BOX/command:/command"
walls=(
  # a throwaway user without rights
  -p DynamicUser=yes -p PrivateUsers=yes -p NoNewPrivileges=yes -p CapabilityBoundingSet= -p RestrictNamespaces=yes
  # no network except its own loopback
  -p PrivateNetwork=yes -p RestrictAddressFamilies='AF_UNIX AF_INET AF_INET6' -p PrivateIPC=yes
  # nothing of the server's files, processes and settings
  -p PrivateTmp=yes -p PrivateDevices=yes -p ProtectHome=tmpfs -p ProtectSystem=strict
  -p ProtectProc=invisible -p ProcSubset=pid -p ProtectKernelTunables=yes -p ProtectControlGroups=yes
  -p InaccessiblePaths="$HIDDEN" -p TemporaryFileSystem=/var/tmp
  -p BindReadOnlyPaths="$READ_ONLY" -p BindPaths="$BOX/out:/out"
  # and not too much of the machine
  -p MemoryMax=2G -p MemorySwapMax=0 -p TasksMax=300 -p CPUQuota=200% -p Nice=15 -p RuntimeMaxSec=600 -p LimitCORE=0
)
paths=(
  -E OUT=/out -E HOME=/tmp -E DB_TMP=/tmp -E LD_LIBRARY_PATH=/tools/lib
  -E PATH=/tools/bin:/tools/mysql/bin:/kit/bin:/usr/local/bin:/usr/bin:/bin
)
start='cp -r /src /tmp/work && cd /tmp/work && exec bash /command'

flock -w 1200 "$LOCK" systemd-run --quiet --wait --pipe --collect --unit="$(basename "$BOX")" \
  "${walls[@]}" "${paths[@]}" bash -c "$start" > "$BOX/log" 2>&1
code=$?
tail -n "$LINES_OUT" "$BOX/log"
echo "exit $code"
exit $code
