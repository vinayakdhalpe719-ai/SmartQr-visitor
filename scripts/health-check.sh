#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/dev-common.sh"
curl --noproxy '*' -fsS "http://127.0.0.1:$DEV_PORT/health.php"
