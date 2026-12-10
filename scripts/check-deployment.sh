#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 1 || ! $1 =~ ^https?://[^/]+ ]]; then
    echo '用法：bash scripts/check-deployment.sh https://your-domain' >&2
    exit 2
fi

site_url=${1%/}
response_body=$(mktemp)
trap 'rm -f -- "$response_body"' EXIT

check_404() {
    local method=$1 path=$2 status
    shift 2

    if ! status=$(curl --disable --silent --show-error --max-time 10 --output "$response_body" \
        --write-out '%{http_code}' --header 'Accept: text/html' "$@" -- "$site_url$path"); then
        echo "$method $path 请求失败" >&2
        return 1
    fi
    if [[ $status != 404 ]]; then
        echo "$method $path 预期 HTTP 404，实际 HTTP $status" >&2
        return 1
    fi
    if [[ $method == GET ]] && ! grep -Fq 'data-testid="site-not-found"' "$response_body"; then
        echo "$method $path 未返回应用的 404 页面，请检查站点的 error_page 和 FastCGI 配置" >&2
        return 1
    fi

    echo "$method $path HTTP 404"
}

check_404 GET /404.html
check_404 HEAD /404.html --head
check_404 GET /zjmf-deployment-check-missing-page
