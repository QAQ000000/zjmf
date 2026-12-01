@if(($CustomDepot['ClientareaGG'] ?? null))
@include('theme::partials.page-script', ['qrScript' => 'qruser-dashboard-notice', 'qrScriptConfig' => [
    'companyNameHtml' => e($Setting['company_name'] ?? ''),
    'titleHtml' => e($Lang['gongg'] ?? ''),
    'closeit' => e($Lang['closeit'] ?? ''),
    'noticeHtml' => e($CustomDepot['ClientareaGG'] ?? ''),
    'domainHtml' => e($CustomDepot['YM'] ?? ''),
    'hoursHtml' => e($CustomDepot['KFZX'] ?? ''),
    'extraHtml' => e($CustomDepot['QT'] ?? ''),
    'noticeColor' => ($CustomDepot['confirmcolor'] ?? null) ?: 'default',
]])
@else
@endif
@include('theme::partials.page-script', ['qrScript' => 'qruser-dashboard-overview', 'qrScriptConfig' => [
    'balanceLabelColor' => $Night ? '#8c909a' : '#000000',
    'credit' => (is_scalar($ClientArea['index']['client']['credit'] ?? null) ? (string) ($ClientArea['index']['client']['credit']) : ''),
    'unpaid' => (is_scalar($ClientArea['index']['invoice_unpaid'] ?? null) ? (string) ($ClientArea['index']['invoice_unpaid']) : ''),
    'element' => (is_scalar($Lang['element'] ?? null) ? (string) ($Lang['element']) : ''),
    'current_balance' => (is_scalar($Lang['current_balance'] ?? null) ? (string) ($Lang['current_balance']) : ''),
    'data_loadingHtml' => e($Lang['data_loading'] ?? ''),
]])
