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
    # Judged by exit status, never by the absence of "error TS": node is not on
    # PATH here, so vue-tsc used to die before checking anything and that read as
    # a pass.
    export PATH="$HOME/.nvm/versions/node/v22.23.2/bin:$PATH"
    # Pages import route helpers generated from routes/*.php; a new route has to
    # exist as a helper before the types can be checked.
    php artisan wayfinder:generate --with-form >/dev/null || { echo "could not generate route helpers"; exit 1; }
    if ./node_modules/.bin/vue-tsc --noEmit > /tmp/otrs_v2_types.log 2>&1; then
        echo "TYPES OK"
    else
        echo "TYPE ERRORS — refusing to build:"
        sed -e 's/\x1b\[[0-9;]*m//g' /tmp/otrs_v2_types.log | head -40
        exit 1
    fi
fi

# Building straight into public/build let the CDN cache files while they were still
# empty, which showed visitors a white page (2026-12-30). So: finished files are
# renamed into place, and the manifests, which make pages use them, go last. Older
# files stay for pages that are already open.
publish() {
    local next=storage/framework/build-next live=public/build file
    # A plain list file: this host has no /dev/fd, so "< <(...)" fails.
    local list=storage/framework/build-next.list
    [ -s "$next/manifest.json" ] || return 1
    [ -z "$(find "$next" -type f -size 0)" ] || return 1
    (cd "$next" && find . -mindepth 2 -type f) > "$list" || return 1
    [ -s "$list" ] || return 1
    while IFS= read -r file; do
        [ -s "$live/$file" ] && continue
        mkdir -p "$live/$(dirname "$file")" || return 1
        cp "$next/$file" "$live/$file.new" && mv "$live/$file.new" "$live/$file" || return 1
    done < "$list"
    # Never switch pages over to files that did not arrive.
    while IFS= read -r file; do
        cmp -s "$next/$file" "$live/$file" || { echo "not published: $file"; return 1; }
    done < "$list"
    for file in "$next"/*.json; do
        cp "$file" "$live/.${file##*/}.new" || return 1
    done
    for file in "$next"/*.json; do
        [ "${file##*/}" = manifest.json ] || mv "$live/.${file##*/}.new" "$live/${file##*/}" || return 1
    done
    mv "$live/.manifest.json.new" "$live/manifest.json"
}

for attempt in 1 2 3 4 5 6; do
    # Short of threads, the bundler sometimes deadlocks instead of panicking. A
    # healthy build takes seconds, so a minute means it is stuck.
    timeout -k 5 60 ./dev.sh build > /tmp/otrs_v2_build_out.log 2>&1
    status=$?
    if grep -q "built in" /tmp/otrs_v2_build_out.log; then
        publish || { echo "BUILD FAILED: could not publish; the live manifest was not switched"; exit 1; }
        echo "BUILD OK (attempt $attempt)"
        exit 0
    fi
    if [ "$status" != 124 ] && [ "$status" != 137 ] && ! grep -qE "global thread pool|Resource temporarily unavailable|EAGAIN|uv_thread_create" /tmp/otrs_v2_build_out.log; then
        echo "BUILD FAILED — not process-cap pressure:"
        sed -e 's/\x1b\[[0-9;]*m//g' /tmp/otrs_v2_build_out.log | tail -30
        exit 1
    fi
    echo "  attempt $attempt: process cap reached, retrying in 8s"
    sleep 8
done
echo "BUILD FAILED after 6 attempts (thread-pool pressure)"
exit 1
