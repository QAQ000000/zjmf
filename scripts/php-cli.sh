# Sourced by project checks. An explicit path must never silently switch runtimes.
if [[ -z ${APP_PHP:-} ]]; then
    if [[ -x /www/server/php/84/bin/php ]]; then
        APP_PHP=/www/server/php/84/bin/php
    else
        APP_PHP=$(command -v php || true)
    fi
fi
if [[ ! -x $APP_PHP ]] || ! "$APP_PHP" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);'; then
    echo 'Set APP_PHP to the absolute path of PHP CLI 8.4.1 or later.' >&2
    exit 2
fi
export APP_PHP
