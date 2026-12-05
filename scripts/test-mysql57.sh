#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_PHP="${APP_PHP:-/www/server/php/84/bin/php}"
export ZJMF_TEST_MYSQL=1
export APP_ENV=testing APP_DEBUG=false DB_CONNECTION=mysql DB_DATABASE=zjmf_test_sentinel DB_PREFIX=
export DB_HOST="${ZJMF_TEST_MYSQL_HOST:-127.0.0.1}" DB_PORT="${ZJMF_TEST_MYSQL_PORT:-15357}"
export DB_USERNAME="${ZJMF_TEST_MYSQL_USER:-zjmf_tests}" DB_PASSWORD="${ZJMF_TEST_MYSQL_PASSWORD:-zjmf-isolated-tests}"
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
exec "$APP_PHP" artisan test --compact --no-ansi --do-not-cache-result "$@"
