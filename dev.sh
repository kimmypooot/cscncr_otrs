#!/usr/bin/env bash
# Wrapper for frontend tooling on this host. Two things have to be set every time:
#
#   1. Node is installed via nvm and is NOT on PATH by default.
#   2. vite-plus is Rust/tokio-based and sizes its thread pools from nproc (48 here).
#      CloudLinux's LVE process cap is lower and enforced in-kernel, so an unconstrained
#      build panics with "OS can't spawn worker thread: Resource temporarily unavailable
#      (os error 11)". ulimit -u does NOT reveal this limit. Capping the pools fixes it
#      with no meaningful slowdown (~5s build).
#      rolldown's own worker pool ignores those variables and takes one thread per
#      visible CPU, so the build is also pinned to one CPU, which it does respect.
set -euo pipefail
export PATH="$HOME/.nvm/versions/node/v22.23.2/bin:$PATH"
export TOKIO_WORKER_THREADS=2 RAYON_NUM_THREADS=2 UV_THREADPOOL_SIZE=2
cd "$(dirname "$0")"
case "${1:-}" in
  build)
    # vp directly, not `npm run build`: npm is a second Node process holding
    # about a dozen threads for the whole build.
    export NODE_OPTIONS="--v8-pool-size=1"
    export ROLLDOWN_WORKER_THREADS=1 ROLLDOWN_MAX_BLOCKING_THREADS=2
    export TOKIO_WORKER_THREADS=1 RAYON_NUM_THREADS=1 UV_THREADPOOL_SIZE=1
    exec taskset -c 0 ./node_modules/.bin/vp build ;;
  dev)   exec npm run dev ;;
  npm)   shift; exec npm "$@" ;;
  *)     echo "usage: ./dev.sh {build|dev|npm <args...>}" >&2; exit 2 ;;
esac
