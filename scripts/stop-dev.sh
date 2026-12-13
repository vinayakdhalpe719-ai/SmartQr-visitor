#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/dev-common.sh"
[[ -f "$DEV_STATE/pid" ]] || exit 0
pid=$(cat "$DEV_STATE/pid")
if [[ "$pid" =~ ^[1-9][0-9]*$ ]] && kill -0 "$pid" 2>/dev/null; then
    command_line=$(ps -p "$pid" -o args=)
    if [[ "$command_line" != *" -S $DEV_HOST:$DEV_PORT $PWD/router.php" ]]; then
        echo "Recorded PID does not identify this SmartVisit server." >&2
        exit 1
    fi
    kill "$pid"
fi
rm "$DEV_STATE/pid"
