@use('Illuminate\Support\Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@include('theme::includes.tablestyle')
@include('theme::includes.pop')
<style>
.main-content {
    overflow: visible!important;
}
</style>

<x-qruser.card>
    <div class="card-body">
        <div class="table-container">
            @include('theme::partials.service-list-filters')
            <div class="table-responsive">
                <table class="table tablelist">
                    <colgroup>
                        <col width="50px">
                        <col>
                        <col>
                        <col>
                        <col>
                        <col>
                        <col>
                        <col width="8%">
                    </colgroup>
                    <thead class="bg-light">
                        <tr>
                            <th class="checkbox">
                                <div class="custom-control custom-checkbox mb-3">
                                    <input type="checkbox" name="headCheckbox" class="custom-control-input" id="customCheck">
                                    <label class="custom-control-label" for="customCheck"></label>
                                </div>
                            </th>
                            <th class="pointer" prop="domainstatus">
                                <span>{{ $Lang['state'] ?? '' }}</span>
                                <span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
                                    <i class="bx bx-caret-up"></i>
                                    <i class="bx bx-caret-down"></i>
                                </span>
                            </th>
                            <th>{{ $Lang['product'] ?? '' }}</th>
                            <th>IP</th>
                            <th class="pointer" prop="nextduedate">
                                <span>{{ $Lang['due_date'] ?? '' }}</span>
                                <span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
                                    <i class="bx bx-caret-up"></i>
                                    <i class="bx bx-caret-down"></i>
                                </span>
                            </th>
                            <th>{{ $Lang['cost'] ?? '' }}</th>
                            <th>{{ $Lang['system'] ?? '' }}</th>
                            <th>{{ $Lang['remarks'] ?? '' }}</th>
                            <th>{{ $Lang['operating'] ?? '' }}</th>
                        </tr>
                    </thead>
                    <tbody id="serviceTbody">
                        @forelse($Service['list'] ?? [] as $list)
                            <tr>
                                <td>
                                    <div class="custom-control custom-checkbox mb-3">
                                        <input type="checkbox" class="custom-control-input row-checkbox" id="customCheck{{ $list['id'] ?? '' }}"
                                        data-status="{{ $list['domainstatus'] ?? '' }}">
                                        <label class="custom-control-label" for="customCheck{{ $list['id'] ?? '' }}"></label>
                                    </div>
                                </td>
                                <td style="position:relative">

                                    <div class="dots" id="service{{ $list['id'] ?? '' }}" style="display:none" data-toggle="tooltip" data-placement="top"
                                        title="{{ $Lang['please_wait_a_moment'] ?? '' }}..." data-host-id="{{ $list['id'] ?? '' }}" onclick="getSingleStatus(this.dataset.hostId)">

                                    </div>

                                    <x-qruser.status :class="'badge-pill font-size-12 status-'.strtolower($list['domainstatus'] ?? '')">{{ $Lang['domainstatus_select_'.strtolower($list['domainstatus'] ?? '')] ?? '' }}</x-qruser.status>
                                </td>
                                <td>
                                    <a href=" servicedetail?id={{ $list['id'] ?? '' }}" class="text-dark">
                                        <strong>{{ $list['productname'] ?? '' }}</strong>
                                    </a><br />
                                    <small class="text-muted">{{ $list['domain'] ?? '' }}</small>
                                </td>

                                <td>
                                    @if($list['dedicatedip'] ?? null)
                                        @if(is_array($list['assignedips'] ?? null) && count($list['assignedips']) > 1)
                                            <span data-toggle="popover" data-trigger="hover" title="" data-html="true" data-content="
                                                <button type='button' class='btn btn-primary service-copy-ips'>{{ e($Lang['copy'] ?? '') }}</button>
                                                @foreach($list['assignedips'] as $ip)
                                                <div>{{ e($ip) }}</div>
                                                @endforeach
                                                ">
                                                <span class="iptd" id="ips{{ $list['id'] ?? '' }}" data-service-ips="{{ Js::encode(array_values($list['assignedips'])) }}">{{ $list['dedicatedip'] ?? '' }} ({{ count($list['assignedips']) }}) </span>
                                            </span>
                                        @else
                                            <span>{{ $list['dedicatedip'] ?? '' }}</span>
                                        @endif
                                    @else
                                        -
                                    @endif

                                </td>
                                <td>
                                    @if(($list['cycle_desc'] ?? null) != '一次性' && ($list['cycle_desc'] ?? null) != '免费')
                                        <span>{{ date("Y-m-d", is_numeric(($list['nextduedate'] ?? null)) ? (int)($list['nextduedate'] ?? null) : (int)strtotime((string)($list['nextduedate'] ?? null))) }}</span>
                                        @if(($list['host_cancel'] ?? null) != '')
                                            <span class="bx bxs-error-circle text-danger" data-toggle="popover" data-trigger="hover"
                                                title="{{ $Lang['disable_and_remove_the_product'] ?? '' }}" data-html="true"
                                                data-content="{{ e(($Lang['cancellation_time'] ?? null)) }}：{{ e(($list['host_cancel']['type'] ?? null)) }}<br>{{ e(($Lang['cancelreason'] ?? null)) }}：{{ e(($list['host_cancel']['reason'] ?? null)) }}"></span>
                                        @endif
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>
                                    <div>
                                        @if(($list['billingcycle'] ?? null) != 'free' && ($list['billingcycle'] ?? null) != 'ontrial')
                                            {{ $list['price_desc'] ?? '' }}/{{ $Lang[$list['billingcycle'] ?? ''] ?? '' }}
                                        @else
                                            {{ $Lang[$list['billingcycle'] ?? ''] ?? '' }}
                                        @endif
                                    </div>
                                    <div class="text-black-50">
                                        {{ (($list['initiative_renew'] ?? null) && ($list['billingcycle'] ?? null) != 'free' && ($list['billingcycle'] ?? null) != 'onetime') ? (($Lang['automatic_renewal_of_balance'] ?? null)) : '' }}</div>
                                </td>
                                <!-- 系统 -->
                                <td>
                                    @if($list['os_url'] ?? null)
                                        @if($list['svg'] ?? null)
                                            <img width="14" height="14" src="/upload/common/system/{{ $list['svg'] ?? '' }}.svg" alt="">
                                        @else
                                            <img width="14" height="14" src="/upload/common/system/{{ getOsSvg(($list['os_url'] ?? null)) }}.svg"
                                            alt="">
                                        @endif
                                        {{ $list['os_url'] ?? '' }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>{{ ($list['notes'] ?? '') ?: '-' }}<i class="bx bx-edit-alt pointer text-primary"
                                    data-host-id="{!! Theme::attribute(($list['id'] ?? null)) !!}" data-note="{!! Theme::attribute(($list['notes'] ?? null)) !!}" onclick="editNotesHandleClick(this.dataset.hostId, this.dataset.note)"></i>
                                </td>
                                <td>
                                    <x-qruser.button :href="'servicedetail?id='.($list['id'] ?? '')" size="sm" class="w-xs">{{ $Lang['operating'] ?? '' }}</x-qruser.button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12">
                                    @if($classifiedList ?? false)
                                        <x-qruser.empty>{{ $Lang['nothing'] ?? '' }}</x-qruser.empty>
                                    @else
                                        <x-qruser.empty>
                                            <div class="empty">
                                                <img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMCA1NlYyNGg0MHYzMnoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMjYgMzdoMjh2MkgyNnptMCA3aDIwdjJIMjZ6bS02LTIwaDQwdjdIMjB6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
                                                <b><p style="text-align:center;"><br>{{ $Lang['nothing'] ?? '' }}</p></b>
                                            </div>
                                        </x-qruser.empty>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="table-footer">
                <div class="table-tools">
                    <x-qruser.button variant="outline-primary" size="sm" class="w-xs" id="readBtn" :disabled="true">{{ $Lang['renew'] ?? '' }}</x-qruser.button>
                    <div class="btn-group">
                        <button class="btn btn-secondary btn-sm dropdown-toggle not-allowed" id="bulkOperation" type="button"
                            data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" disabled>
                            {{ $Lang['products_launched'] ?? '' }} <i class="mdi mdi-chevron-down"></i>
                        </button>
                        <div class="dropdown-menu">
                            <a class="dropdown-item" href="#" onclick="handleOperating('on')">{{ $Lang['batch_operation'] ?? '' }}</a>
                            <a class="dropdown-item" href="#" onclick="handleOperating('off')">{{ $Lang['shut_down'] ?? '' }}</a>
                            <a class="dropdown-item" href="#" onclick="handleOperating('reboot')">{{ $Lang['restart'] ?? '' }}</a>
                            <a class="dropdown-item" href="#" onclick="handleOperating('hard_off')">{{ $Lang['hard_shutdown'] ?? '' }}</a>
                            <a class="dropdown-item" href="#" onclick="handleOperating('hard_reboot')">{{ $Lang['hard_restart'] ?? '' }}</a>
                        </div>
                    </div>
                </div>
                @include('theme::partials.service-list-pagination')
            </div>
        </div>
    </div>
</x-qruser.card>

<style>
.dots {
cursor: pointer;
width: 15px;
height: 15px;
border-radius: 50%;
border: 1px solid #fff;
position: absolute;
top: 6px;
left: 6px;
}

.on_color {
background-color: #3fbf70;
}

.ing_color {
background-color: #f5f5f5;
}

.off_color {
background-color: #e31519;
}

.unknown_color {
background-color: #c0c0c0;
}

.error_color {
background-color: #959799;
}

.not_support_color {
background-color: #2d2d2d;
}
</style>

@include('theme::partials.service-list-notes')
@include('theme::partials.service-list-scripts')
