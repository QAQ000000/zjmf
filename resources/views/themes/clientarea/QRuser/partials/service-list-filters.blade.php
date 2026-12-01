@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="table-header">
    <div class="table-filter">
        <div class="row">
            <div class="col">
                <a href="../cart" class="btn btn-sm btn-primary w-xs">{{ $Lang['cart'] ?? '' }}</a>
                <select class="selectpicker" id="statusSel" data-style="btn-default" title="{{ $Lang['please_select_status'] ?? '' }}" multiple>
                    @foreach($Service['domainstatus'] ?? [] as $key => $status)
                        <option value="{{ $key }}" @selected($sslList ?? false)>{{ ($sslList ?? false) ? ($status['name'] ?? '') : ($Lang['domainstatus_select_'.strtolower($key)] ?? '') }}</option>
                    @endforeach
                </select>
                @if($nav_info['orderFuc'] ?? false)
                    <a href="{{ Theme::url(($nav_info['orderFucUrl'] ?? null), false) }}" class="btn btn-sm btn-primary w-xs">{{ $Lang[($sslList ?? false) ? 'cart' : 'ordering_products'] ?? '' }}</a>
                @endif
            </div>
        </div>
    </div>
    @foreach(hook('template_after_service_domainstatus_selected') as $item)
        {!! \App\Services\Theme\ThemeOutput::installedPluginHtml($item) !!}
    @endforeach
    <div class="table-search">
        <div class="row justify-content-end">
            <div class="col-sm-6">
                <div class="search-box">
                    <div class="position-relative">
                        <input type="text" class="form-control" id="searchInp" placeholder="{{ $Lang['search_by_keyword'] ?? '' }}">
                        <i class="bx bx-search-alt search-icon" id="searchIcon"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
