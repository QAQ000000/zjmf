@extends('admin.layouts.app')
@section('content')
@if($ErrorMsg ?? false)
    @include('admin.error.alert', ['value' => $ErrorMsg])
@endif

@if($SuccessMsg ?? false)
    @include('admin.error.notifications', ['value' => $SuccessMsg, 'url' => ''])
@endif
<style>
    .page-item{
        width: 26px;
        text-align: center;
    }
</style>
<section class="admin-main">
    <div class="container-fluid">
        <div class="page-container">
            <div class="card">
                <div class="card-body">
                    <div class="help-block">
                        {{ $Lang['plug_in_tips'] ?? null }}
                    </div>
                    <div class="table-container">
                        <div class="table-header">
                            <div class="table-filter">
                                <div class="row">
                                    <div class="col">
                                         <btn class="btn btn-primary w-xs"
                                             onclick="window.open('https://market.idcsmart.com/shop/#/app-store?app_type=addons')">
                                              {{ $Lang['moreInterFace'] ?? null }}                                         </btn>
                                    </div>
                                </div>
                            </div>
                            <div class="table-search">
                                <div class="row justify-content-end">
                                    <div class="search-box" style="padding-right:15px;">
                                        <div class="position-relative table-tools">
                                            <input type="text" class="form-control" id="searchInp" placeholder="{{ $Lang['enter_keywords'] ?? null }}">
                                            <btn class="btn btn-primary w-xs" id="searchIcon"><i class="fas fa-search"></i> {{ $Lang['search'] ?? null }}</btn>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="table-body table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead class="thead-light">
                                <tr>
                                    <th class="center ">{{ $Lang['plug_in_name'] ?? null }}</th>
                                    <th>{{ $Lang['plug_in_id'] ?? null }}</th>
                                    <th>{{ $Lang['describe'] ?? null }}</th>
                                    <th>{{ $Lang['author'] ?? null }}</th>
                                    <th>{{ $Lang['current_version'] ?? null }}</th>
                                    <th>{{ $Lang['latest_version'] ?? null }}</th>
                                    <th>{{ $Lang['state'] ?? null }}</th>
                                    <th>{{ $Lang['operating'] ?? null }}</th>
                                </tr>
                                </thead>

                                <tbody>
                                @foreach(($Plugins ?? []) as $vo)
                                    <tr>
                                        <td>{{ $vo['title'] ?? null }}<br>{{ $vo['menu'] ?? null }}</td>
                                        <td>{{ $vo['name'] ?? null }}</td>
                                        <td>{{ $vo['description'] ?? null }}</td>
                                        <td>{{ $vo['author'] ?? null }}</td>
                                        <td>{{ $vo['version'] ?? null }}</td>
                                        <td>{{ $vo['app_version'] ?? null }}</td>
                                        <td>{{ (($status[($vo['status'] ?? null)] ?? null) ?? null) }}</td>
                                        <td>
                                            @if(($vo['status'] ?? null)==3)
                                                <button  class="btn btn-xs btn-primary js-ajax-dialog-btn" type="button"
                                                        onclick="plinstall('{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['name'] ?? null) !!}')">{{ $Lang['install'] ?? null }}</button>
                                            @else
                                                @if(($vo['update_btn'] ?? null))

                                                        <button  class="btn btn-xs btn-success" type="button"
                                                                onclick="plupdate('{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['name'] ?? null) !!}','{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['app_id'] ?? null) !!}')" @if(($vo['update_disable'] ?? null)) disabled @endif>
                                                            <span @if(($vo['update_disable'] ?? null)) data-toggle="tooltip" data-placement="top" title="{{ $Lang['to_update_tips'] ?? null }}" @endif>{{ $Lang['to_update'] ?? null }} </span></button>

                                                @endif

                                                @if(($vo['status'] ?? null)==0)
                                                    <button class="btn btn-xs btn-success" type="button"
                                                       onclick="pltoggle('{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['id'] ?? null) !!}','{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['status'] ?? null) !!}')">{{ $Lang['enable'] ?? null }}</button>
                                                @else
                                                <button class="btn btn-xs btn-warning" type="button"
                                                       onclick="pltoggle('{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['id'] ?? null) !!}','{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['status'] ?? null) !!}')">{{ $Lang['disable'] ?? null }}</button>
                                                @endif
                                                 <button class="btn btn-xs btn-danger" type="button"
                                                      onclick="pluninstall('{!! \App\Services\Theme\ThemeOutput::jsFragment($vo['id'] ?? null) !!}')">{{ $Lang['uninstall'] ?? null }}</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                        <div class="table-footer">
                            <div class="table-pagination">
                                <div class="table-pageinfo mr-2">
                                    <span>{{ $Lang['common'] ?? null }} {{ $pageInfo['count'] ?? null }} {{ $Lang['strips'] ?? null }}</span>
                                    <span class="mx-2">{{ $Lang['each_page'] ?? null }}                                        <select name="limit" id="limitSel" style="width: 60px;border-color:#ddd;border-radius:4px;background:#fff">
                                              <option value="10" @selected(($pageInfo['limit'] ?? null)==10)>10</option>
                                              <option value="15" @selected(($pageInfo['limit'] ?? null)==15)>15</option>
                                              <option value="20" @selected(($pageInfo['limit'] ?? null)==20)>20</option>
                                              <option value="50" @selected(($pageInfo['limit'] ?? null)==50)>50</option>
                                              <option value="100" @selected(($pageInfo['limit'] ?? null)==100)>100</option>
                                        </select> {{ $Lang['strips'] ?? null }}</span>
                                </div>
                                <ul class="pagination pagination-sm">
                                    {{ $pageInfo['pages'] ?? '' }}                                </ul>
                            </div>
                        </div>
                        <!--<div class="table-footer">
                            <div class="table-pagination">
                                <div class="table-pageinfo">
                                    每页显示 10 条数据
                                </div>
                                <nav>
                                    <ul class="pagination">
                                        <li class="page-item disabled"><a class="page-link" href="#">上一页</a></li>
                                        <li class="page-item"><a class="page-link" href="#">1</a></li>
                                        <li class="page-item active"><a class="page-link" href="#">2</a></li>
                                        <li class="page-item"><a class="page-link" href="#">3</a></li>
                                        <li class="page-item"><a class="page-link" href="#">下一页</a></li>
                                    </ul>
                                </nav>
                            </div>
                        </div>-->
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 提示框 -->
<div class="modal" tabindex="-1" role="dialog" id="comfirmModal">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['prompt'] ?? null }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="tipContent">

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">{{ $Lang['cancel'] ?? null }}</button>
                <button type="button" class="btn btn-primary" id="sureBtn">{{ $Lang['determine'] ?? null }}</button>
            </div>
        </div>
    </div>
</div>
</div>
<script>
console.log(localStorage.getItem('zjmf_lang_file_name'))
    $(function(){
        $('[data-toggle="tooltip"]').tooltip();
    })
    // 安装
    function plinstall(name) {
        $('#comfirmModal').modal('show')
        $('#tipContent').text(@js($Lang['are_you_sure_install'] ?? null))
        $(document).on('click', '#sureBtn', function () {
            $.ajax({
                type: "POST",
                url: @js('/'.$Admin.'/pl_install'),
                data: {
                    name: name,
                    module: 'addons'
                },
                success: function (data) {
                    if (data.status == 200) {
                        toastr.success(data.msg, undefined, { escapeHtml: true })
                        location.reload()
                    } else
                        toastr.error(data.msg, undefined, { escapeHtml: true })
                }

            });
        });
    }

    // 更新
    function plupdate(name, app_id) {
        $('#comfirmModal').modal('show')
        $('#tipContent').text(@js($Lang['are_you_sure_to_update'] ?? null))
        $(document).on('click', '#sureBtn', function () {
            $(this).html('<i class="fa fa-spinner fa-pulse fa-3x fa-fw" style="\n' +
                '    font-size: 14px;\n' +
                '    margin-right: 4px;\n' +
                '"></i>').append(document.createTextNode(@js($Lang['determine'] ?? '')));
            $(this).attr('disabled', true);
            var _this = this;
            $.ajax({
                type: "POST",
                url: @js('/'.$Admin.'/pl_update'),
                data: {
                    name: name,
                    app_id: app_id,
                    module: 'addons'
                },
                success: function (data) {
                    $(_this).text(@js($Lang['determine'] ?? null));
                    $(_this).attr('disabled', false);
                    if (data.status == 200) {
                        toastr.success(data.msg, undefined, { escapeHtml: true })
                        location.reload()
                    } else
                        toastr.error(data.msg, undefined, { escapeHtml: true })
                }

            });
        });
    }

    // 卸载
    function pluninstall(id) {
        $('#comfirmModal').modal('show')
        $('#tipContent').text(@js($Lang['are_you_sure_uninstall'] ?? null))
        $(document).on('click', '#sureBtn', function () {
            $.ajax({
                type: "POST",
                url: @js('/'.$Admin.'/pl_uninstall'),
                data: {
                    id: id,
                },
                success: function (data) {

                    if (data.status == 200) {
                        toastr.success(data.msg, undefined, { escapeHtml: true })
                        location.reload()
                    } else
                        toastr.error(data.msg, undefined, { escapeHtml: true })
                }


            });
        });

    }

    // 启用/禁用
    function pltoggle(id, status) {
        $('#comfirmModal').modal('show')
        var obj = {}
        if (status == 0) {
            obj = {
                id: id,
                enable: '1'
            }
            $('#tipContent').text(@js($Lang['are_you_sure_to_enable_it'] ?? null))
        } else {
            obj = {
                id: id,
                disable: '1',
            }
            $('#tipContent').text(@js($Lang['are_you_sure_to_disable_it'] ?? null))
        }
        $(document).on('click', '#sureBtn', function () {
            $.ajax({
                type: "POST",
                url: @js('/'.$Admin.'/pl_toggle'),
                data: obj,
                success: function (data) {

                    if (data.status == 200) {
                        toastr.success(data.msg, undefined, { escapeHtml: true })
                        location.reload()
                    } else
                        toastr.error(data.msg, undefined, { escapeHtml: true })
                }

            });
        });

    }

    const pluginListUrl = @js('/'.$Admin.'/plugins');
    const pluginQuery = @js(collect($Get ?? [])->only(['keywords', 'page', 'limit', 'languagesys'])->filter(static fn ($value) => is_scalar($value))->all());
    function openPluginList(changes) {
        const query = new URLSearchParams({ ...pluginQuery, ...changes });
        window.location.href = pluginListUrl + '?' + query.toString();
    }
    $("#limitSel").blur(function () {
        openPluginList({ limit: this.value, page: 1 });
    });
    const search = $('#searchInp').val(pluginQuery.keywords ?? '');
    function searchPlugins() {
        openPluginList({ keywords: search.val(), page: 1 });
    }
    search.on('keydown', function (e) {
        if (e.keyCode == 13) searchPlugins();
    });
    $('#searchIcon').on('click', searchPlugins);

</script>
@endsection
