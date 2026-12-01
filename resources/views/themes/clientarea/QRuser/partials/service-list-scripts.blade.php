@use('App\Services\Theme\BladeRenderer')
@use('Illuminate\Support\Js')

@php
    $query = [];
    foreach (['groupid', 'keywords', 'sort', 'orderby', 'page', 'limit'] as $key) {
        $value = $themeQuery[$key] ?? '';
        $query[$key] = is_scalar($value) ? (string) $value : '';
    }

    $statuses = $themeQuery['domain_status'] ?? [];
    $serviceListConfig = [
        'query' => $query,
        'statuses' => is_array($statuses) ? array_values(array_filter($statuses, 'is_string')) : [],
        'defaultStatuses' => ($sslList ?? false)
            ? ['Pending', 'Active', 'Verifiy_Active', 'Overdue_Active', 'Issue_Active', 'Cancelled', 'Deleted']
            : ['Pending', 'Active', 'Suspended'],
        'hostIds' => array_values(array_column($Service['list'] ?? [], 'id')),
        'labels' => [
            'copySucceeded' => $Lang['copy_succeeded'] ?? '',
            'powerAllowed' => ($classifiedList ?? false) ? ['已激活'] : ['已激活', '已啟動', 'Active'],
        ],
        'urls' => [
            'list' => 'service',
            'renew' => '/mulitrenew',
            'provision' => '/provision/default',
            'remark' => '/host/remark',
        ],
    ];

    $script = BladeRenderer::assetUrl($themeAssetRoot, 'assets/js/service-list.js');
    $scriptFile = public_path(ltrim($script, '/'));
    $version = is_file($scriptFile) ? substr(hash_file('sha256', $scriptFile), 0, 12) : '';
@endphp

<script src="@themeAsset('assets/libs/clipboard/clipboard.min.js')"></script>
<script src="{{ $script }}?v={{ $version }}" data-service-list="{{ Js::encode($serviceListConfig) }}"></script>
