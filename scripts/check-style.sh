#!/usr/bin/env bash
# Keep new files formatted without rewriting legacy controllers and bundled drivers.
set -euo pipefail
cd "$(dirname "$0")/.."
source scripts/php-cli.sh
base=${1:-HEAD}
paths=('app/*.php' 'config/*.php' 'database/*.php' 'routes/*.php' 'scripts/*.php' 'tests/*.php')
{
    git diff --diff-filter=A --name-only -z "$base" -- "${paths[@]}"
    git ls-files --others --exclude-standard -z -- "${paths[@]}"
} | xargs -0 -r "$APP_PHP" -d disable_functions= vendor/bin/pint --test --
