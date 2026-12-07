#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_PHP="${APP_PHP:-/www/server/php/84/bin/php}"
export ZJMF_TEST_MYSQL=1
export APP_ENV=testing APP_DEBUG=false DB_CONNECTION=mysql DB_DATABASE=zjmf_test_sentinel DB_PREFIX=
export DB_HOST="${ZJMF_TEST_MYSQL_HOST:-127.0.0.1}" DB_PORT="${ZJMF_TEST_MYSQL_PORT:-15357}"
export DB_USERNAME="${ZJMF_TEST_MYSQL_USER:-zjmf_tests}" DB_PASSWORD="${ZJMF_TEST_MYSQL_PASSWORD:-zjmf-isolated-tests}"
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
# php.ini disables proc_open/putenv/exec. `artisan test` re-spawns phpunit through
# Symfony Process, which needs exactly those functions, and the child does not inherit
# `-d`. Invoking phpunit directly keeps everything in one process, and the -d flags
# below apply to it. Output stays the same shape, so the caller's parsing is unaffected.
exec "$APP_PHP" -d disable_functions= -d opcache.enable_cli=0 -d opcache.jit=0 \
    -d memory_limit=1G \
    vendor/bin/phpunit --colors=never --do-not-cache-result "$@"
