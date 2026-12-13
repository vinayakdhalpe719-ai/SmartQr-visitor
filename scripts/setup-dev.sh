#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/dev-common.sh"
"$PHP_BIN" --ri pdo_mysql >/dev/null
if [[ "${1:-}" == "--migrate" ]]; then
    "$PHP_BIN" scripts/migrate.php
fi
"$PHP_BIN" scripts/check-db.php
