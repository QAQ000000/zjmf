#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_PHP="${APP_PHP:-/www/server/php/84/bin/php}"

if [[ $# -ne 0 ]]; then
    echo 'Usage: bash scripts/check-source.sh' >&2
    exit 2
fi

node scripts/check-source-regressions.cjs
exec "$APP_PHP" -d opcache.enable_cli=0 -d opcache.jit=0 scripts/check-app-file-size.php
