@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('theme::partials.page-script', ['qrScript' => 'qruser-dashboard-summary', 'qrScriptConfig' => [
    'statuses' => implode(',', array_filter((array) ($themeQuery['domain_status'] ?? []), 'is_scalar')),
    'credit' => (is_scalar($ClientArea['index']['client']['credit'] ?? null) ? (string) ($ClientArea['index']['client']['credit']) : ''),
    'unpaid' => (is_scalar($ClientArea['index']['invoice_unpaid'] ?? null) ? (string) ($ClientArea['index']['invoice_unpaid']) : ''),
    'element' => (is_scalar($Lang['element'] ?? null) ? (string) ($Lang['element']) : ''),
    'data_loadingHtml' => e($Lang['data_loading'] ?? ''),
    'webUrl' => Theme::url($Setting['web_url'] ?? null, false),
    'groupid' => (is_scalar($themeQuery['groupid'] ?? null) ? (string) ($themeQuery['groupid']) : ''),
    'keywords' => (is_scalar($themeQuery['keywords'] ?? null) ? (string) ($themeQuery['keywords']) : ''),
    'sort' => (is_scalar($themeQuery['sort'] ?? null) ? (string) ($themeQuery['sort']) : ''),
    'orderby' => (is_scalar($themeQuery['orderby'] ?? null) ? (string) ($themeQuery['orderby']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
]])
