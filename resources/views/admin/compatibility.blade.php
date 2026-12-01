@extends('admin.layouts.app')
@section('content')

<section class="admin-main">
  <div class="container-fluid">
    <div class="page-container">
      <div class="card">
        <div class="card-body">
          <!--<div class="btn-group" role="group" aria-label="...">
						@foreach(($navTabs ?? []) as $tab)
						<button type="button" class="btn btn-default">{{ ($tab ?? null) }}</button>
						@endforeach
					</div>-->
          <div class="help-block">
            {{ ($tip ?? null) }}          </div>
          <div class="table-container">
            <div class="table-header">
              <div class="table-tools">
                <a href="#" class="btn btn-success w-sm nohide">
                  <i class="fas fa-plus-circle"></i> {{ ($btnText ?? null) }}                </a>
                <!-- <select class="form-control" id="sort">
									@foreach(($search ?? []) as $kk => $sh)
										<option value="{{ ($kk ?? null) }}" @selected($kk==($Get['sort'] ?? null))>{{ ($sh ?? null) }}</option>
									@endforeach
								</select>
								<input type="text" class="form-control" placeholder="输入关键字" value="{{ $Get['searchText'] ?? null }}" id="searchText">
								<btn class="btn btn-primary w-xs" onClick="searchClick()"><i class="fas fa-search"></i> 搜索</btn> -->
                <!-- <btn class="btn btn-success w-xs"><i class="fas fa-plus-circle"></i> {{ ($btnText ?? null) }}</btn> -->
                <btn class="btn btn-outline-secondary w-xs" id="search-more">高级搜索</btn>
                <form id="navTabsForm" action="" method="GET">
                  <input id="typeValue" name="type" hidden="hidden" value="{{ ($type ?? null) }}" />
                </form>
                <div class="status-filter" id="navTabs">
                  @foreach(($navTabs ?? []) as $nt)
                  <div class="filter-item {{ ($nt['name'] ?? null) == ($type ?? null) ? 'selected' : '' }}" data-value="{{ $nt['name'] ?? null }}">{{ $nt['label'] ?? null }}</div>
                  @endforeach
                </div>
              </div>
            </div>
            <form id="searchForm" action="" method="GET">
              <div class="more-search">
                <div class="search-row">
                  @foreach(($seachList ?? []) as $sl)
                  @if(($sl['type'] ?? null) == 'date')
                  <div class="search-item">
                    <label class="label">{{ $sl['label'] ?? null }}</label>
                    <div class="input-container">
                      <input type="text" name="{{ $sl['name'] ?? null }}" class="form-control datetime" value="{{ $sl['content'] ?? null }}">
                    </div>
                  </div>
                  @elseif(($sl['type'] ?? null) == 'select')
                  <div class="search-item">
                    <label class="label">{{ $sl['label'] ?? null }}</label>
                    <div class="input-container">
                      <select class="form-control" name="{{ $sl['name'] ?? null }}">
                        @foreach((($sl['list'] ?? null) ?? []) as $list)
                        <option value="{{ $list['value'] ?? null }}" @if(($list['value'] ?? null)==($sl['content'] ?? null))selected="selected" @endif>{{ $list['label'] ?? null }}</option>
                        @endforeach
                      </select>
                    </div>
                  </div>
                  @else
                  <div class="search-item">
                    <label class="label">{{ $sl['label'] ?? null }}</label>
                    <div class="input-container">
                      <input type="text" name="{{ $sl['name'] ?? null }}" class="form-control" value="{{ $sl['content'] ?? null }}">
                    </div>
                  </div>
                  @endif
                  @endforeach
                  <input name="page" value="{{ ($page ?? null) }}" hidden="hidden" />
                  <input id="typeValue" name="type" hidden="hidden" value="{{ ($type ?? null) }}" />
                  <div class="search-item">
                    <label class="label"></label>
                    <div class="input-container">
                      <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i>
                        搜索 </button>
                      <button class="btn btn-outline-secondary" type="reset">重置</button>
                    </div>
                  </div>
                </div>
              </div>
            </form>
            <div class="table-body table-responsive">
              <table class="table table-bordered table-hover">
                <caption>

                  <div class="action">
                    选中的项目：
                    <button type="button" class="btn btn-success btn-sm">核验通过</button>
                    <button type="button" class="btn btn-warning btn-sm">取消订单</button>
                    <button type="button" class="btn btn-danger btn-sm">批量删除</button>
                  </div>
                  <div class="static">
                    总计：<span class="amount">
                      @if(($datalist['0'] ?? null) && ($datalist['0']['prefix'] ?? null))
                      {{ $datalist['0']['prefix'] ?? null }}                      @else
                      ¥
                      @endif
                      {{ ($price_total ?? null) }}                      @if(($datalist['0'] ?? null) && ($datalist['0']['suffix'] ?? null))
                      {{ $datalist['0']['suffix'] ?? null }}                      @else
                      元
                      @endif
                    </span>
                    &nbsp;&nbsp;
                    本页总计：<span class="amount">
                      @if(($datalist['0'] ?? null) && ($datalist['0']['prefix'] ?? null))
                      {{ $datalist['0']['prefix'] ?? null }}                      @else
                      ¥
                      @endif
                      {{ ($price_total_page ?? null) }}                      @if(($datalist['0'] ?? null) && ($datalist['0']['suffix'] ?? null))
                      {{ $datalist['0']['suffix'] ?? null }}                      @else
                      元
                      @endif
                    </span>
                  </div>
                </caption>
                <thead class="thead-light">
                  <tr>
                    <!-- <th class="checkbox">
											<div class="custom-control custom-checkbox">
												<input type="checkbox" class="custom-control-input" id="customCheckHead"
													name="headCheckbox">
												<label class="custom-control-label" for="customCheckHead">&nbsp;</label>
											</div>
										</th> -->
                    @foreach(($titleList ?? []) as $tl)
                    <th class="center">{{ ($tl ?? null) }}</th>
                    @endforeach
                  </tr>
                </thead>
                <tbody>
                  @foreach(($datalist ?? []) as $dd)
                  <tr>
                    <td><a>{{ $dd['id'] ?? null }}</a></td>
                    <td><a>{{ $dd['username'] ?? null }}</a></td>
                    <td>
                      <div><a>{{ $dd['hosts']['0']['name'] ?? null }}</a></div>
                      <div>{{ $dd['hosts']['0']['domain'] ?? null }}</div>
                    </td>
                    <td>{{ !empty($dd['hosts'][0]) ? ($dd['hosts'][0]['dedicatedip'] ?? '') : '-' }}</td>
                    <td>{{ $dd['create_time_format'] ?? null }}</td>
                    <td>
                      @if(($dd['cycle'] ?? null))
                      {{ $dd['amount'] ?? null }}/{{ $dd['cycle'] ?? null }}                      @else
                      {{ $dd['amount'] ?? null }}                      @endif
                    </td>
                    <td>
                      <!-- <div >{{ $dd['pay_status']['name'] ?? null }}</div>
                    <div style="color: #999;">{{ $dd['payment'] ?? null }}</div> -->
                      @if(($dd['pay_status']['name'] ?? null)&&($dd['pay_status']['color'] ?? null))
                      <div style="color:{{ preg_match('/\A(?:#[a-f0-9]{3,8}|[a-z]+)\z/i', $dd['pay_status']['color'] ?? '') ? $dd['pay_status']['color'] : '' }};">{{ $dd['pay_status']['name'] ?? null }}</div>
                      <div style="color: #999;">{{ $dd['payment'] ?? null }}</div>
                      @else
                      <div> {{ is_scalar($dd['pay_status'] ?? null) ? $dd['pay_status'] : '' }}</div>
                      <div style="color: #999;">{{ $dd['payment'] ?? null }}</div>
                      @endif

                    </td>
                    <!-- <td>{{ $dd['order_status']['name'] ?? null }}</td> -->
                    <td>
                      <div style="color:{{ preg_match('/\A(?:#[a-f0-9]{3,8}|[a-z]+)\z/i', $dd['order_status']['color'] ?? '') ? $dd['order_status']['color'] : '' }}">
                        {{ $dd['order_status']['name'] ?? null }}                      </div>

                    </td>
                    <td>
                      {{ $dd['sum'] ?? null }}                    </td>
                  </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            @includeIf('admin.pageSize')
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 添加弹窗 -->
<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog " role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">{{ ($modalTitle ?? null) }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <form id="modalForm" class="form" method="get">
          @foreach(($modalList ?? []) as $ml)
          @if(($ml['type'] ?? null) == 'date')
          <div class="form-group row {{ !empty($ml['required']) ? 'invalid' : '' }}">
            <label class="{{ !empty($ml['required']) ? 'require' : '' }}">{{ $ml['label'] ?? null }}</label>
            <div class="col-sm-9">
              <input type="text" name="{{ $ml['name'] ?? null }}" class="form-control datetime" value="{{ $ml['content'] ?? null }}">
              @if(($ml['required'] ?? null))
              <div class="invalid-feedback">
                {{ $ml['tip'] ?? null }}              </div>
              @endif
            </div>
          </div>
          @elseif(($ml['type'] ?? null) == 'select')
          <div class="form-group row {{ !empty($ml['required']) ? 'invalid' : '' }}">
            <label class="{{ !empty($ml['required']) ? 'require' : '' }}">{{ $ml['label'] ?? null }}</label>
            <div class="col-sm-9">
              <select class="form-control" name="{{ $ml['name'] ?? null }}">
                @foreach((($ml['list'] ?? null) ?? []) as $ll)
                <option value="{{ $ll['value'] ?? null }}">{{ $ll['label'] ?? null }}                  @if(($ll['uid'] ?? null))
                  <input name="uid" hidden="hidden" value="{{ $ll['uid'] ?? null }}" />
                  @endif
                </option>
                @endforeach
              </select>
            </div>
          </div>
          @elseif(($ml['type'] ?? null) == 'checkbox')
          <div>{{ $ml['label'] ?? null }} 组件暂缺</div>
          @else
          <div class="form-group row {{ !empty($ml['required']) ? 'invalid' : '' }}">
            <label class="{{ !empty($ml['required']) ? 'require' : '' }}">{{ $ml['label'] ?? null }}</label>
            <div class="col-sm-9">
              <input type="text" name="{{ $ml['name'] ?? null }}" class="form-control" value="{{ $ml['content'] ?? null }}">
              @if(($ml['required'] ?? null))
              <div class="invalid-feedback">
                {{ $ml['tip'] ?? null }}              </div>
              @endif
            </div>
          </div>
          @endif
          @endforeach

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">关闭</button>
            <button type="button" id="submit" class="btn btn-primary">保存</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
  $('#submit').click(function() {
    var modalForm = $("#modalForm").serialize();
    $.post("accounts", modalForm, function(res) {
      alert(res.msg);
    });
  })

  function deleteClick(id) {
    var cfm = confirm('此操作将永久删除该文件, 是否继续?');
    if (cfm) {
      $.ajax({
        type: 'POST',
        url: 'delete_ticket_status',
        contentType: 'application/json;charset=UTF-8',
        dataType: 'json',
        data: JSON.stringify({
          id: id
        }),
        success: function(res, textStatus, jqXHR) {
          alert(res.msg);
          if (res.status == 200) {
            setTimeout(function() {
              location.reload();
            }, 1000);
          }
        }
      });
    } else {
      console.log('取消');
    }
  }
</script>
@endsection