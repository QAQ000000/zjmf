    <div class="col-sm-12 dnhider">
        <div class="app-expense-alert">
            <span class="app-expense-alert__decoration">
                <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue">
                </i>
            </span>
            <div class="app-expense-alert__info">
                {{ $Lang['opening_time'] ?? '' }}：{{ date("Y-m-d H:i:s", is_numeric(($Userinfo['user']['create_time'] ?? null)) ? (int)($Userinfo['user']['create_time'] ?? null) : (int)strtotime((string)($Userinfo['user']['create_time'] ?? null))) }}
                <a href="loginlog" class="btn btn-sm btn-primary">
                    <i class="bx bx-paper-plane"></i>{{ $Lang['log_in'] ?? '' }}
                </a>
                <br /><br />
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1 || ($Userinfo['user']['phonenumber'] ?? null) != ($ClientArea['index']['client']['phonenumber'] ?? null))
                <a href="security">
                    {{ $Lang['name_no'] ?? '' }}（
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1)
                    {{ $Lang['name_real'] ?? '' }}@else
@endif
@if(!($Userinfo['user']['email'] ?? null))
                    {{ $Lang['name_email'] ?? '' }} @else
@endif
@if(($Userinfo['user']['phonenumber'] ?? null))
@else{{ $Lang['phone_number'] ?? '' }}@endif
                    ）{{ $Lang['name_travel'] ?? '' }}！
                </a>
@else
                {{ $Lang['name_yes'] ?? '' }}@endif

            </div>
        </div>
    </div>
    <div class="col-sm-12">
        <div class="card">
            <div class="card-body p-0">
                <div class="card-body-info">
                    <div class="funds-items">
                        <div class="funds-item-info">
                            <div>
                                <div class="zdusertx">
                                    <div class="d-flex align-items-center justify-content-center user-center_header">@if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr(($Userinfo['user']['username'] ?? null),0,1))){{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}@elseif(preg_match("/^[\x7f-\xff]*$/", substr(($Userinfo['user']['username'] ?? null),0,3))){{ substr((string)($Userinfo['user']['username'] ?? null), 0,3) }}@else{{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}@endif</div>
                                </div>
                            </div>
                            <div class="ml-3 zduxx">
                                <div class="zduserxx">
                                    <span><b>{{ $Lang['welcomeyoubeback'] ?? '' }}</b></span>
                                    <span class="user-center_name">
                                        <a href="/details">{{ $Userinfo['user']['username'] ?? '' }}</a>
                                    </span>
                                    <span>
                                        <a data-toggle="tooltip" data-original-title="{{ $Lang['usergroup'] ?? '' }}{{ (($Userinfo['client_group']['group_name'] ?? null)) ? (($Userinfo['client_group']['group_name'] ?? null)) : (($Lang['ptyh'] ?? null)) }}" class="zdyhz" style="background:{{ (($Userinfo['client_group']['group_colour'] ?? null) !== null && ($Userinfo['client_group']['group_colour'] ?? null) !== '' ? ($Userinfo['client_group']['group_colour'] ?? null) : " #666") }};">
                                            <i class="bx bxs-user-detail"></i>{{ (($Userinfo['client_group']['group_name'] ?? null)) ? (($Userinfo['client_group']['group_name'] ?? null)) : (($Lang['ptyh'] ?? null)) }}
                                        </a>
                                    </span>
                                    @if(($Userinfo['user']['phonenumber'] ?? null))<span>{{ $Lang['login_account'] ?? '' }}：{{ (($Userinfo['user']['phonenumber'] ?? null)) ? (substr((string)($Userinfo['user']['phonenumber'] ?? null), 0,3)) . ('****') . (substr((string)($Userinfo['user']['phonenumber'] ?? null), 7)) : '' }}</span>@else<span>{{ $Lang['login_account'] ?? '' }}：{{ $Userinfo['user']['email'] ?? '' }}</span>@endif

                                    <span>{{ $Lang['account_id'] ?? '' }}:{{ $Userinfo['user']['id'] ?? '' }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="funds-item-other">
                            <a href="addfunds" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['current_balance'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['client']['credit'] ?? '' }}</div>
                            </a>
                            <a href="supporttickets" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['pending_work_order'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['ticket_count'] ?? '' }}</div>
                            </a>
                            <a href="billing" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['unpaid_order'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['order_count'] ?? '' }}</div>
                            </a>
                            <a href="service?groupid=340" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['number_of_products'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['host'] ?? '' }}</div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
