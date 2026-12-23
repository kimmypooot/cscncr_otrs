#!/bin/bash
# Serialised front-end build.
#
# The bundler's Rust core panics with "the global thread pool has not been
# initialized: WouldBlock (os error 11)" when this account hits its in-kernel
# process cap — which is invisible to `ulimit -u`. One build at a time, with
# backoff, is the difference between a flaky build and a failing one.
set -u
cd "$(dirname "$0")"
LOCK=/tmp/otrs_v2_build.lock
exec 9>"$LOCK"
echo "waiting for build lock..."
flock 9 || { echo "could not acquire build lock"; exit 1; }
echo "build lock acquired"
# Type-check FIRST. Vite does not type-check, so a Vue page can reference an
# undefined name, build perfectly, and then throw the moment it renders. That is
# exactly what happened: documents/Index.vue and Form.vue called
# `documents.index()` with no import, the build was green for days, and the
# pages crashed on load. A green build is not evidence the page runs.
if [ "${SKIP_TYPECHECK:-0}" != "1" ]; then
    echo "type-checking..."
    if ! ./node_modules/.bin/vue-tsc --noEmit 2>&1 | tee /tmp/otrs_v2_types.log | grep -q "error TS"; then
        echo "TYPES OK"
    else
        echo "TYPE ERRORS — refusing to build:"
        sed -e 's/\x1b\[[0-9;]*m//g' /tmp/otrs_v2_types.log | grep "error TS" | head -30
        exit 1
    fi
fi

for attempt in 1 2 3 4 5 6; do
    if ./dev.sh build 2>&1 | tee /tmp/otrs_v2_build_out.log | grep -q "built in"; then
        echo "BUILD OK (attempt $attempt)"
        exit 0
    fi
    if ! grep -q "global thread pool" /tmp/otrs_v2_build_out.log; then
        echo "BUILD FAILED — not a thread-pool panic:"
        sed -e 's/\x1b\[[0-9;]*m//g' /tmp/otrs_v2_build_out.log | tail -30
        exit 1
    fi
    echo "  attempt $attempt: thread-pool panic, retrying in 20s"
    sleep 20
done
echo "BUILD FAILED after 6 attempts (thread-pool pressure)"
exit 1
