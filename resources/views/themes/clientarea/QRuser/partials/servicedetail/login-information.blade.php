@php
    $host = $Detail['host_data'] ?? [];
    $canReset = $loginPanel === 'cloud'
        && in_array('crack_pass', array_column($Detail['module_button']['control'] ?? [], 'func'), true);
    $canCrack = $loginPanel === 'zjmfdcim';
@endphp

<template id="serviceDetailLoginInformation">
    <div>{{ $Lang['user_name'] ?? '' }}：{{ $host['username'] ?? '' }}</div>
    <div>
        {{ $Lang['password'] ?? '' }}：<span id="poppwd">{{ $host['password'] ?? '' }}</span>
        <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="poppwdcopy" data-clipboard-action="copy" data-clipboard-target="#poppwd"></i>
    </div>
    <div>{{ $Lang['port'] ?? '' }}：{{ ($host['port'] ?? null) == '0' ? ($Lang['defaults'] ?? '') : ($host['port'] ?? '') }}</div>
    @if(($host['domainstatus'] ?? '') === 'Active' && $canReset)
        <div>
            <button type="button" class="service_module_button ml-2 mt-2 left_wrap_btn fs-12" data-func="crack_pass" data-type="default"
                data-host-id="{{ $themeQuery['id'] ?? '' }}" data-host-type="{{ $host['type'] ?? '' }}"
                onclick="service_module_button($(this), this.dataset.hostId, this.dataset.hostType)">{{ $Lang['reset_password'] ?? '' }}</button>
        </div>
    @elseif(($host['domainstatus'] ?? '') === 'Active' && $canCrack)
        <div>
            <button type="button" class="btn btn-primary btn-sm waves-effect waves-light dcim_service_module_button"
                data-func="crack_pass" data-type="default" data-host-id="{{ $themeQuery['id'] ?? '' }}"
                onclick="dcim_service_module_button($(this), this.dataset.hostId)">{{ $Lang['crack_password'] ?? '' }}</button>
        </div>
    @elseif($loginPanel === 'cloud')
        <div></div>
    @endif
</template>
