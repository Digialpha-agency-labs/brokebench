#!/bin/bash
# box.sh <model file name> <command...> : one small open model in a closed box, with the command next to it.
#
# llama-server listens on the box's own loopback. The command gets $OUT, and what it writes there comes back to
# .box-out-local. Three cores at most, lowest priority, 5 GB, 6 hours, one model at a time (the lock is shared with
# everything else on that server that runs a model). The run belongs to the server: a broken connection loses nothing.
set -u

ROOT=$(cd "$(dirname "$0")/.." && pwd)
. "$ROOT/local.env" || exit 2
MODEL=${1:?model file name}
shift
case "$MODEL" in */* | *..*) echo "only the name of the file" >&2; exit 2 ;; esac

CONTEXT=32768
NAME="mlai-$(date +%s)-$$"
BOX=/var/tmp/$NAME
SSH="ssh -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4 $BOX_HOST"

PACK=$(mktemp -d)
trap 'rm -rf "$PACK"' EXIT

again() { # tries a step again when the connection broke (255); every step may safely run twice
  local attempt code
  for attempt in 1 2 3 4 5 6; do
    "$@"
    code=$?
    [ $code -ne 255 ] && return $code
    sleep $((attempt * 10))
  done
  return 255
}

mkdir "$PACK/work"
(cd "$ROOT" && COPYFILE_DISABLE=1 tar c --no-xattrs --exclude .git --exclude '.box-out*' --exclude results \
  --exclude local.env .) | tar x -C "$PACK/work" || exit 2
printf '%s' "$*" > "$PACK/cmd"

cat > "$PACK/start" <<START
#!/bin/bash
cp -r /src /tmp/work && cd /tmp/work || exit 2
LD_LIBRARY_PATH=/tools/local-ai/llama /tools/local-ai/llama/llama-server -m /tools/local-ai/models/$MODEL \\
  --host 127.0.0.1 --port 8080 -c $CONTEXT -np 1 -t 3 --jinja --reasoning-budget 0 --no-webui > /out/server.log 2>&1 &
server=\$!
for second in \$(seq 300); do
  kill -0 \$server 2>/dev/null || { echo "the model server stopped"; tail -5 /out/server.log; exit 5; }
  curl -fs -m 2 http://127.0.0.1:8080/health > /dev/null && break
  sleep 1
done
bash /cmd
code=\$?
kill \$server
exit \$code
START

# What the box may see, and nothing else.
cat > "$PACK/go" <<GO
#!/bin/bash
exec 9>/var/tmp/mlai.lock
flock -w 21600 9 || { echo "another model is still running"; exit 3; }
[ -f $BOX_TOOLS/local-ai/models/$MODEL ] || { echo "no such model file"; exit 2; }
free=\$(awk '/MemAvailable/{print int(\$2/1024)}' /proc/meminfo)
[ \$free -ge 6000 ] || { echo "REFUSED: \$free MB free on the server"; exit 3; }
systemd-run --quiet --wait --pipe --collect --unit=$NAME \\
  -p DynamicUser=yes -p PrivateUsers=yes -p NoNewPrivileges=yes -p CapabilityBoundingSet= -p RestrictNamespaces=yes \\
  -p PrivateNetwork=yes -p RestrictAddressFamilies='AF_UNIX AF_INET AF_INET6' -p PrivateIPC=yes \\
  -p PrivateTmp=yes -p PrivateDevices=yes -p ProtectHome=tmpfs -p ProtectSystem=strict \\
  -p ProtectProc=invisible -p ProtectKernelTunables=yes -p ProtectControlGroups=yes \\
  -p TemporaryFileSystem=/var/tmp \\
  -p BindReadOnlyPaths='$BOX_TOOLS:/tools $BOX_KIT:/kit $BOX/work:/src $BOX/cmd:/cmd $BOX/start:/start' \\
  -p BindPaths=$BOX/out:/out \\
  -p MemoryMax=5G -p MemorySwapMax=0 -p TasksMax=300 -p CPUQuota=300% -p Nice=19 -p CPUWeight=5 \\
  -p OOMScoreAdjust=1000 -p RuntimeMaxSec=21600 -p LimitCORE=0 \\
  -E OUT=/out -E HOME=/tmp -E PATH=/tools/bin:/kit/bin:/usr/local/bin:/usr/bin:/bin bash /start
GO

send() {
  COPYFILE_DISABLE=1 tar cz --no-xattrs -C "$PACK" work cmd start go | $SSH "mkdir -p -m 755 $BOX/out \
    && tar xz -C $BOX --no-same-owner && chmod -R a+rX $BOX/work $BOX/cmd && chmod a+rx $BOX/start \
    && chmod 700 $BOX/go && chmod 1777 $BOX/out"
}
# mkdir works only once, so a repeated launch cannot start the model a second time.
launch() {
  $SSH -n "systemd-run --quiet --collect --unit=$NAME-go bash -c 'mkdir $BOX/started || exit
    $BOX/go > $BOX/log 2>&1; echo \$? > $BOX/code.new; mv $BOX/code.new $BOX/code' 2> /dev/null
    for i in \$(seq 20); do [ -e $BOX/started ] && exit 0; sleep 1; done; exit 1"
}
# One short look: the exit code, "running", or "gone" when the run ended without a code (a restart of the server).
look() {
  $SSH -n "running=\$(systemctl is-active $NAME-go); cat $BOX/code 2> /dev/null && exit
    [ \$running = active ] && echo running || echo gone"
}
clean_up() { # neither a process nor a file stays on the server
  again $SSH -n "systemctl stop $NAME-go.service $NAME.service 2> /dev/null; rm -rf $BOX" \
    || echo "could not clean up $BOX" >&2
}
fetch() {
  rm -rf "$PACK/out"
  mkdir "$PACK/out"
  $SSH -n "tar cz -C $BOX/out ." > "$PACK/out.tar" || return 255
  tar xz -C "$PACK/out" -f "$PACK/out.tar"
}

again send || { echo "could not copy to the server" >&2; clean_up; exit 2; }
again launch || { echo "could not start" >&2; clean_up; exit 2; }
echo "started $NAME"
while :; do
  code=$(look)
  case $code in
    '' | running) sleep 20 ;; # no answer: the line is broken, the run goes on
    gone) echo "the run ended without a result" >&2; clean_up; exit 2 ;;
    *) break ;;
  esac
done

again $SSH -n "tail -n ${LINES_OUT:-20} $BOX/log"
again fetch || { echo "the result is still on the server: $BOX" >&2; exit 4; }
rm -rf "$ROOT/.box-out-local"
mv "$PACK/out" "$ROOT/.box-out-local"
clean_up
exit "$code"
