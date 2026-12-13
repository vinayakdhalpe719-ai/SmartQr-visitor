#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
PHP_BIN=${PHP_BIN:-php}
if ! command -v "$PHP_BIN" >/dev/null && [[ -x /workspace/scratch/smartvisit-php/php ]]; then
    PHP_BIN=/workspace/scratch/smartvisit-php/php
fi
DEV_PORT=${DEV_PORT:-3000}
DEV_HOST=${DEV_HOST:-127.0.0.1}
DEV_STATE=${DEV_STATE:-"${TMPDIR:-/tmp}/smartvisit-dev-$(id -u)-$DEV_PORT"}
umask 077
mkdir -p "$DEV_STATE/sessions"
