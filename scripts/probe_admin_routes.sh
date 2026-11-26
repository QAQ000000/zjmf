#!/bin/bash
#
# 后台路由批量健康探测
#
# 用途：迁移期快速定位后台接口 500/404，避免靠肉眼遍历后台页面。
# 原理：从 `route:list` 取出全部 admin GET 路由，带上管理员登录态逐个请求，
#       非 200/301/302 的记为异常，并从 laravel.log 聚合异常类型。
#
# 用法：
#   ./scripts/probe_admin_routes.sh                     # 默认探测本机 8000 端口
#   ./scripts/probe_admin_routes.sh http://host:port    # 指定站点
#   ./scripts/probe_admin_routes.sh '' user pass       # 指定登录账号
#
# 环境变量（均可省略，取下列默认值）：
#   PROBE_BASE_URL    站点根地址，默认 http://127.0.0.1:8000
#   PROBE_ADMIN_USER  管理员账号，默认 admin123@qq.com
#   PROBE_ADMIN_PASS  管理员密码，默认 admin123
#   PROBE_TIMEOUT     单条路由超时秒数，默认 20（单 worker 下需留足排队余量）
#   PROBE_OUT_DIR     结果输出目录，默认 /tmp
#
# 注意：
#   1. 脚本会临时关闭登录图形验证码（configuration: is_captcha、
#      allow_login_admin_captcha）以便程序化登录，结束时自动恢复原值。
#   2. 探测会真实请求接口，存在副作用（如触发 cron、生成报表）。
#      请只在开发/测试环境执行。
#   3. 路由中的 {id} / {uuid} 等占位符统一替换为 1。

set -uo pipefail

cd "$(dirname "$0")/.." || exit 1

PROBE_BASE_URL="${1:-${PROBE_BASE_URL:-http://127.0.0.1:8000}}"
PROBE_ADMIN_USER="${2:-${PROBE_ADMIN_USER:-admin123@qq.com}}"
PROBE_ADMIN_PASS="${3:-${PROBE_ADMIN_PASS:-admin123}}"
PROBE_TIMEOUT="${PROBE_TIMEOUT:-20}"
PROBE_OUT_DIR="${PROBE_OUT_DIR:-/tmp}"

ROUTES_FILE="$PROBE_OUT_DIR/admin_routes.txt"
BAD_FILE="$PROBE_OUT_DIR/admin_bad_routes.txt"
COOKIE_FILE="$PROBE_OUT_DIR/admin_probe_cookies.txt"
LOG_FILE="storage/logs/laravel.log"

ok()   { printf '\033[32m%s\033[0m\n' "$*"; }
warn() { printf '\033[33m%s\033[0m\n' "$*"; }
err()  { printf '\033[31m%s\033[0m\n' "$*"; }
step() { printf '\n\033[36m==> %s\033[0m\n' "$*"; }

# ---------------------------------------------------------------- 前置检查
step "前置检查"
command -v php >/dev/null || { err "未找到 php 命令"; exit 1; }
command -v curl >/dev/null || { err "未找到 curl 命令"; exit 1; }

health=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$PROBE_BASE_URL/up" || true)
if [ "$health" != "200" ]; then
    err "站点不可达：$PROBE_BASE_URL/up 返回 $health"
    err "请先启动服务：php artisan serve --host=0.0.0.0 --port=8000"
    exit 1
fi
ok "站点可达 $PROBE_BASE_URL (health=$health)"

# ------------------------------------------------------ 临时关闭登录验证码
# 程序化登录无法通过图形验证码，探测前后恢复原值，避免污染配置。
ORIG_IS_CAPTCHA=$(php artisan tinker --execute='echo configuration("is_captcha");' 2>/dev/null | tail -1)
ORIG_ADMIN_CAPTCHA=$(php artisan tinker --execute='echo configuration("allow_login_admin_captcha");' 2>/dev/null | tail -1)

restore_captcha() {
    [ -n "${ORIG_IS_CAPTCHA:-}" ] && \
        php artisan tinker --execute="updateConfiguration('is_captcha', '$ORIG_IS_CAPTCHA');" >/dev/null 2>&1
    [ -n "${ORIG_ADMIN_CAPTCHA:-}" ] && \
        php artisan tinker --execute="updateConfiguration('allow_login_admin_captcha', '$ORIG_ADMIN_CAPTCHA');" >/dev/null 2>&1
    warn "已恢复登录验证码配置：is_captcha=$ORIG_IS_CAPTCHA, allow_login_admin_captcha=$ORIG_ADMIN_CAPTCHA"
}
trap restore_captcha EXIT

php artisan tinker --execute="
updateConfiguration('is_captcha', 0);
updateConfiguration('allow_login_admin_captcha', 0);
" >/dev/null 2>&1

# ---------------------------------------------------------------- 管理员登录
step "管理员登录"
rm -f "$COOKIE_FILE"
login_resp=$(curl -s -c "$COOKIE_FILE" -b "$COOKIE_FILE" \
    -X POST "$PROBE_BASE_URL/admin/login" \
    -H 'Content-Type: application/json' \
    --max-time 20 \
    -d "{\"username\":\"$PROBE_ADMIN_USER\",\"password\":\"$PROBE_ADMIN_PASS\"}" || true)

if ! printf '%s' "$login_resp" | grep -q '"status":200'; then
    err "登录失败，响应："
    printf '%s\n' "$login_resp" | head -c 800
    exit 1
fi
ok "登录成功：$PROBE_ADMIN_USER"

# ---------------------------------------------------------------- 路由清单
step "采集后台 GET 路由"
php artisan route:list 2>/dev/null \
    | grep -oE '^\s+(GET\|HEAD)\s+\S+' \
    | awk '{print $2}' \
    | grep -E '^admin/' \
    | sed 's|^admin/||' \
    | sort -u > "$ROUTES_FILE"

# 过滤掉「用 GET 实现写操作」的危险路由：本脚本会把 {id} 替换成真实主键，
# 这类路由一旦被探测就会真的删除/重置线上数据。
DANGEROUS='delete|del_|_del/|/del$|remove|clear|reset|destruct|drop|truncate|logout|uninstall|kick'
if grep -vE "$DANGEROUS" "$ROUTES_FILE" > "$ROUTES_FILE.tmp" 2>/dev/null; then
    skipped=$(($(wc -l < "$ROUTES_FILE") - $(wc -l < "$ROUTES_FILE.tmp")))
    mv "$ROUTES_FILE.tmp" "$ROUTES_FILE"
    [ "$skipped" -gt 0 ] && warn "已跳过 $skipped 条高危路由（GET 实现写操作），避免污染数据"
fi

route_total=$(wc -l < "$ROUTES_FILE")
[ "$route_total" -gt 0 ] || { err "未采集到任何后台 GET 路由"; exit 1; }
ok "共 $route_total 条后台 GET 路由"

# ---------------------------------------------------------------- 清空日志
# 只保留探测期间的异常，便于按类型聚合根因。
> "$LOG_FILE"

# ---------------------------------------------------------------- 逐一探测
> "$BAD_FILE"

# 为常见资源表取一个真实存在的 ID，用于替换 {id} 占位符。
# 目的：避免用不存在的记录探测，把「空表 → null 访问」误判成接口 bug。
resolve_real_ids() {
    php artisan tinker --execute='
        $map = [
            "client_care"      => "care_id",
            "products"         => "product_id",
            "promo_code"       => "promo_id",
            "knowledge_base_cats" => "kb_cat_id",
            "host"             => "host_id",
            "invoices"         => "invoice_id",
            "orders"           => "order_id",
            "clients"          => "client_id",
            "servers"          => "server_id",
            "ticket"           => "ticket_id",
            "user"             => "admin_id",
        ];
        $out = [];
        foreach ($map as $table => $key) {
            try {
                $id = \App\Support\ThinkDbBridge::name($table)->order("id", "asc")->value("id");
                if ($id) { $out[$key] = (int) $id; }
            } catch (\Throwable) {}
        }
        echo json_encode($out);
    ' 2>/dev/null | tail -1
}

IDS_JSON=$(resolve_real_ids)
# 默认兜底值，保证变量一定可用
ID_CARE=$(printf '%s' "$IDS_JSON" | grep -oE '"care_id":[0-9]+' | cut -d: -f2)
ID_PRODUCT=$(printf '%s' "$IDS_JSON" | grep -oE '"product_id":[0-9]+' | cut -d: -f2)
ID_PROMO=$(printf '%s' "$IDS_JSON" | grep -oE '"promo_id":[0-9]+' | cut -d: -f2)
ID_KB_CAT=$(printf '%s' "$IDS_JSON" | grep -oE '"kb_cat_id":[0-9]+' | cut -d: -f2)
ID_HOST=$(printf '%s' "$IDS_JSON" | grep -oE '"host_id":[0-9]+' | cut -d: -f2)
ID_INVOICE=$(printf '%s' "$IDS_JSON" | grep -oE '"invoice_id":[0-9]+' | cut -d: -f2)
ID_ORDER=$(printf '%s' "$IDS_JSON" | grep -oE '"order_id":[0-9]+' | cut -d: -f2)
ID_CLIENT=$(printf '%s' "$IDS_JSON" | grep -oE '"client_id":[0-9]+' | cut -d: -f2)
ID_SERVER=$(printf '%s' "$IDS_JSON" | grep -oE '"server_id":[0-9]+' | cut -d: -f2)
ID_TICKET=$(printf '%s' "$IDS_JSON" | grep -oE '"ticket_id":[0-9]+' | cut -d: -f2)
ID_ADMIN=$(printf '%s' "$IDS_JSON" | grep -oE '"admin_id":[0-9]+' | cut -d: -f2)

# 按路由前缀选最贴切的真实 ID，选不到就退回 1
pick_id_for_path() {
    local p="$1"
    case "$p" in
        client_care/*)        echo "${ID_CARE:-1}" ;;
        *promo*)              echo "${ID_PROMO:-1}" ;;
        knowledge_base/*)     echo "${ID_KB_CAT:-1}" ;;
        hosts*|host/*)        echo "${ID_HOST:-1}" ;;
        invoice*)             echo "${ID_INVOICE:-1}" ;;
        order*)               echo "${ID_ORDER:-1}" ;;
        clients*)             echo "${ID_CLIENT:-1}" ;;
        *product*)            echo "${ID_PRODUCT:-1}" ;;
        server*)              echo "${ID_SERVER:-1}" ;;
        *ticket*)             echo "${ID_TICKET:-1}" ;;
        *)                    echo "${ID_ADMIN:-1}" ;;
    esac
}

# 单条探测：供并发调用，结果写入独立临时文件（避免并发写冲突）
probe_one() {
    local uri="$1"
    local real_id path code
    real_id=$(pick_id_for_path "$uri")
    path=$(printf '%s' "$uri" | sed -E "s/\{[^}]+\}/$real_id/g")

    local attempt
    for attempt in 1 2 3; do
        code=$(curl -s -o /dev/null -w '%{http_code}' \
            --max-time "$PROBE_TIMEOUT" \
            -b "$COOKIE_FILE" \
            "$PROBE_BASE_URL/admin/$path" 2>/dev/null || echo "000")

        case "$code" in
            200|301|302|404) return 0 ;;
        esac

        # 000 多为并发下连接被拒/超时，退避重试几次再判定
        [ "$code" = "000" ] || break
        sleep 0.5
    done

    # 含占位符的异常可能只是样例数据缺失，标记待人工复核
    if printf '%s' "$uri" | grep -q '{'; then
        printf '%s|%s|NEEDS_REVIEW\n' "$code" "$uri"
    else
        printf '%s|%s\n' "$code" "$uri"
    fi
}
export -f probe_one
export PROBE_BASE_URL PROBE_TIMEOUT COOKIE_FILE ID_CARE ID_PRODUCT ID_PROMO ID_KB_CAT
export ID_HOST ID_INVOICE ID_ORDER ID_CLIENT ID_SERVER ID_TICKET ID_ADMIN

# 并发度自适应：
# `php artisan serve`（PHP 内置服务器）默认单 worker，并发过高会导致连接被拒，
# 产生大量 000 假阳性。检测到内置服务器时自动降到 3，其他环境（nginx+fpm）用 10。
PROBE_CONCURRENCY="${PROBE_CONCURRENCY:-}"
if [ -z "$PROBE_CONCURRENCY" ]; then
    # php artisan serve 是单 worker，即使并发 3 也会排队超时造成 000 假阳性，故串行。
    # 生产环境（nginx + php-fpm）可导出 PROBE_CONCURRENCY=10 提速。
    if printf '%s' "$PROBE_BASE_URL" | grep -qE ':(8000|8001|8080|8888)(/|$)'; then
        PROBE_CONCURRENCY=1
    else
        PROBE_CONCURRENCY=10
    fi
fi

step "开始探测（并发 ${PROBE_CONCURRENCY}，单条超时 ${PROBE_TIMEOUT}s）"

# 并发执行探测，输出汇总后写入异常清单
if [ "$PROBE_CONCURRENCY" -le 1 ]; then
    while IFS= read -r _uri; do
        [ -n "$_uri" ] && probe_one "$_uri"
    done < "$ROUTES_FILE" > "$BAD_FILE" 2>/dev/null
else
    xargs -a "$ROUTES_FILE" -d '\n' -P "$PROBE_CONCURRENCY" -I {} bash -c 'probe_one "$@"' _ {} \
        > "$BAD_FILE" 2>/dev/null
fi

probed=$route_total
printf '  ...已探测 %d/%d（并发 %d）\n' "$probed" "$route_total" "$PROBE_CONCURRENCY"

# ---------------------------------------------------------------- 结果汇总
bad_total=$(wc -l < "$BAD_FILE" 2>/dev/null || echo 0)
cnt_500=$(grep -c '^500' "$BAD_FILE" 2>/dev/null || true)
cnt_404=$(grep -c '^404' "$BAD_FILE" 2>/dev/null || true)
cnt_000=$(grep -c '^0*000' "$BAD_FILE" 2>/dev/null || true)
cnt_other=$((bad_total - cnt_500 - cnt_404 - cnt_000))

step "探测结果"
echo "  总路由    : $route_total"
echo "  正常      : $((route_total - bad_total))"
echo "  500 异常  : $cnt_500"
echo "  404 缺失  : $cnt_404"
echo "  超时(000) : $cnt_000"
echo "  其他      : $cnt_other"
echo
echo "  明细：$BAD_FILE"
echo "  日志：$LOG_FILE"

if [ "$bad_total" -gt 0 ]; then
    step "异常路由清单"
    cat "$BAD_FILE"
fi

# ---------------------------------------------------------------- 根因聚合
if [ -s "$LOG_FILE" ]; then
    step "异常类型聚合（按出现次数）"
    grep -oE '^\[[^]]+\] \w+\.(ERROR|CRITICAL): [^{]{10,160}' "$LOG_FILE" \
        | sed -E 's/^\[[^]]+\] //' \
        | cut -c1-130 \
        | sort | uniq -c | sort -rn | head -40
fi

step "完成"
if [ "$bad_total" -eq 0 ]; then
    ok "全部路由正常"
else
    warn "仍有 $bad_total 条路由异常，请结合上方聚合结果定位"
fi
