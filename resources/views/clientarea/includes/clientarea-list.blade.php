<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<!-- start：资源列表 -->
<h4 class="mb-4 card-title d-flex justify-content-between">
    <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['resource_list'] ?? null) ?? null)) }}</span>
    @if(($ClientArea['hostlist'] ?? null))
    <a class="fs-12 font-weight-normal" href="service">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_instances'] ?? null) ?? null)) }}</a>
    @else
    <a class="fs-12 font-weight-normal" href="cart">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_Create'] ?? null) ?? null)) }}</a>
    @endif
</h4>
<div class="h100p user-center_resources table-responsive">
    <table class="table table-bordered mb-0">
        <colgroup>
            <col width="25%">
            <col width="25%">
            <col width="25%">
            <col width="15%">
            <col width="10%">
        </colgroup>
        <thead class="bg-light">
            <tr>
                <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['machine_status'] ?? null) ?? null)) }}</th>
                <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['host_name'] ?? null) ?? null)) }}</th>
                <th class="pointer" prop="nextduedate">{{ \App\Services\Theme\BladeRenderer::text((($Lang['due_date'] ?? null) ?? null)) }}                    <span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
                        <i class="bx bx-caret-up"></i>
                        <i class="bx bx-caret-down"></i>
                    </span>
                </th>
                <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['cost'] ?? null) ?? null)) }}</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
            @if(($ClientArea['hostlist'] ?? null))
            @foreach((($ClientArea['hostlist'] ?? null) ?? []) as $list)
            <tr>
                <td scope="row">
                    <span class="user-center_dot mr-1 bg-success"></span>
                    {{ \App\Services\Theme\BladeRenderer::text((($list['domainstatus_desc'] ?? null) ?? null)) }}                </td>
                <td>
                    <a href="servicedetail?id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" class="text-dark">{{ \App\Services\Theme\BladeRenderer::text((($list['productname'] ?? null) ?? null)) }}({{ \App\Services\Theme\BladeRenderer::text((($list['domain'] ?? null) ?? null)) }})</a>
                </td>
                <td>@if(($list['billingcycle'] ?? null)!="free" && ($list['cycle_desc'] ?? null)!='一次性'){{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['nextduedate'] ?? null) ?? null)) ? (int)(($list['nextduedate'] ?? null) ?? null) : (int)strtotime((string)(($list['nextduedate'] ?? null) ?? null)))) }}@else - @endif</td>
                <td>@if(($list['billingcycle'] ?? null)!="free"){{ \App\Services\Theme\BladeRenderer::text((($list['price_desc'] ?? null) ?? null)) }}/{{ \App\Services\Theme\BladeRenderer::text((($list['cycle_desc'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($list['cycle_desc'] ?? null) ?? null)) }}@endif</td>
                <td>{{ \App\Services\Theme\BladeRenderer::text((($list['dedicatedip'] ?? null) ?? null)) }}</td>
            </tr>
            @endforeach
            @else
            <tr>
                <td colspan="8">
                    <div class="no-data">
                        <div class="empty">
                            <img src="@themeAsset('assets/static/images/empty.svg')">
                            <p style="text-align:center;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_content'] ?? null) ?? null)) }}</p>
                        </div>
                    </div>
                </td>
            </tr>
            @endif
        </tbody>
    </table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
    <div class="table-tools">
    </div>
    <div class="table-pagination">
        <div class="table-pageinfo mr-2">
            <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($ClientArea['Total'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
            <span class="mx-2">
                {{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}                <select name="" id="sourcelimitSel">
                    <option value="5" @if(($ClientArea['Limit'] ?? null)==5)selected<?php ?>@endif>5 </option>
                            <option value="10" @if(($ClientArea['Limit'] ?? null)==10)selected<?php ?>@endif>10 </option>
                            <option value="15" @if(($ClientArea['Limit'] ?? null)==15)selected<?php ?>@endif>15 </option>
                            <option value="20" @if(($ClientArea['Limit'] ?? null)==20)selected<?php ?>@endif>20 </option>
                            <option value="50" @if(($ClientArea['Limit'] ?? null)==50)selected<?php ?>@endif>50 </option>
                            <option value="100" @if(($ClientArea['Limit'] ?? null)==100)selected<?php ?>@endif>100
                            </option>
                            </select> {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
                            </div>
                            <ul class="pagination pagination-sm">
                        {{ \App\Services\Theme\BladeRenderer::text((($ClientArea['Pages'] ?? null) ?? null)) }}                        </ul>
        </div>
    </div>
    <script>
        $(function () {
        // 排序
        $('.bg-light th').on('click', function () {
        if (!$(this).attr('prop')) return false
        getSourceList('sort', $(this).attr('prop'))
        })
        //改变排序样式
        changeStyle()
        function changeStyle() {
        $('.bg-light th.pointer span').children().css('color','rgba(0, 0, 0, 0.1)')
        let index
        let sort = localStorage.getItem('sort')
        if( sort=== 'desc') {
        index = 1
        } else if(sort=== 'asc'){
        index = 0
        }
        $('.bg-light th.pointer span').children().eq(index).css('color','rgba(0, 0, 0, 0.8)')
        }
        // 每页数量选择改变
        $('#sourcelimitSel').on('change', function () {
        getSourceList('limit')
        })
        // 分页
        $('.page-link').on('click', function (e) {
        e.preventDefault()
        $.get('' + $(this).attr('href'), function (data) {
        $('#sourceListBox').html(data)
        })
        })
        })
        function getSourceList(searchType, orderby) {
        // 搜索条件
        var searchObj = {
        action: 'list'
        }
        if (searchType == 'sort') {
        searchObj.sort = (localStorage.getItem('sort') == 'asc') ? 'desc' : 'asc'
        localStorage.setItem('sort', searchObj.sort)
        searchObj.orderby = orderby
        }
        if (searchType == 'limit') {
        searchObj.limit = $('#sourcelimitSel').val()
        searchObj.page = 1
        }
        $.ajax({
        type: "get",
        url: '' + '/clientarea',
        data: searchObj,
        success: function (data) {
        $('#sourceListBox').html(data)
        }
        });
        }
    </script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
