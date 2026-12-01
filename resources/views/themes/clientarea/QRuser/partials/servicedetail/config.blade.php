@once
    @php
        $detailScriptConfig = [
            'id' => is_scalar($themeQuery['id'] ?? null) ? (string) $themeQuery['id'] : '',
            'hostId' => (string) ($Detail['host_data']['id'] ?? ''),
            'domainStatus' => (string) ($Detail['host_data']['domainstatus'] ?? ''),
            'showPowerStatus' => (string) ($Detail['module_power_status'] ?? ''),
            'showTrafficUsage' => (string) ($Detail['host_data']['show_traffic_usage'] ?? ''),
            'assignedIps' => (array) ($Detail['host_data']['assignedips'] ?? []),
            'passwordRules' => $Detail['host_data']['password_rule']['rule'] ?? null,
            'labels' => array_intersect_key($Lang ?? [], array_flip([
                'copy_succeeded', 'unknown', 'traffic_usage', 'hour', 'day', 'whole',
                'inflow_flow', 'outflow_flow', 'data_loading', 'no_data_available',
            ])),
        ];
    @endphp
    @include('theme::partials.servicedetail.script', ['script' => 'config', 'detailScriptConfig' => $detailScriptConfig])
@endonce
