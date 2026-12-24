#!/usr/bin/env bash
# run.sh <panel> [keep|demo|clean]: the tests (or, with demo, a server to look at) on a test panel of this computer.
#   bash tests/run.sh byteprint-live1          every route, then everything of ours is removed
#   bash tests/run.sh byteprint-live1 demo     a server with saves to look at, left running
#   bash tests/run.sh byteprint-live1 clean    takes it away
# The pretended API runs in a container of ours (satfx-fake-$panel) in the panel's network, with the test server's folder.
set -e; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; panel=${1:?which panel}; box=$1-panel-1; what=${2:-run}
docker rm -f satfx-fake-$panel >/dev/null 2>&1 || true
docker image inspect byteprint-satfx-test:1 >/dev/null 2>&1 || docker build -q -t byteprint-satfx-test:1 "$(cygpath -w "$PWD/tests" 2>/dev/null || echo tests)"
docker exec "$box" sh -c 'rm -rf /tmp/satfx; mkdir -p /tmp/satfx'
tar -cf - tests | docker exec -i "$box" tar -C /tmp/satfx -xf -
if [ "$what" = clean ]; then docker exec "$box" php /tmp/satfx/tests/setup.php clean; exit; fi
script=panel.php; [ "$what" = demo ] && script=start.php
docker exec "$box" timeout 1200 php /tmp/satfx/tests/$script "$([ "$what" = keep ] && echo keep || echo run)" & test=$!
uuid=
for _ in $(seq 300); do uuid=$(docker exec "$box" cat /tmp/satfx/uuid 2>/dev/null || true); [ -n "$uuid" ] && break; sleep 1; done
folder=/var/lib/$panel/data/$uuid
# As the owner of the files, so that both the node and the pretended server can write them.
[ -n "$uuid" ] && who=$(docker run --rm -v "$folder:/d" byteprint-game:1 stat -c %u:%g /d) && docker run -d --name satfx-fake-$panel --network "container:$box" --user "$who" -e SERVER_PORT=59790 -e PYTHONUNBUFFERED=1 \
    -v "$folder:/home/container" -w /home/container byteprint-game:1 python fake.py >/dev/null
code=0; wait $test || code=$?
[ "$what" != run ] || node tests/here.mjs || code=1
if [ "$what" = run ]; then docker rm -f satfx-fake-$panel >/dev/null 2>&1 || true; fi
exit $code
