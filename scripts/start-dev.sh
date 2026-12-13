#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/dev-common.sh"
if [[ -f "$DEV_STATE/pid" ]] && kill -0 "$(cat "$DEV_STATE/pid")" 2>/dev/null; then
    echo "Development server PID already recorded at $DEV_STATE/pid."
    exit 1
fi
nohup "$PHP_BIN" -d "session.save_path=$DEV_STATE/sessions" -d display_errors=0 \
    -S "$DEV_HOST:$DEV_PORT" "$PWD/router.php" </dev/null >"$DEV_STATE/server.log" 2>&1 &
pid=$!
printf '%s\n' "$pid" > "$DEV_STATE/pid"
for attempt in {1..30}; do
    if ! kill -0 "$pid" 2>/dev/null; then
        cat "$DEV_STATE/server.log" >&2
        exit 1
    fi
    if curl --noproxy '*' -fsS "http://127.0.0.1:$DEV_PORT/" >/dev/null 2>&1; then
        echo "SmartVisit started on $DEV_HOST:$DEV_PORT. Log: $DEV_STATE/server.log"
        exit 0
    fi
    sleep .1
done
echo "HTTP startup check failed. See $DEV_STATE/server.log." >&2
exit 1
