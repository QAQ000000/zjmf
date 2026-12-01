@use('App\Services\Theme\ThemeOutput', 'Theme')
@use('Illuminate\Support\Js', 'Js')

<!-- 重装系统弹窗 -->
<div class="modal fade" id="dcimModuleReinstall" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ $Lang['reinstall_system'] ?? '' }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form id="rebuildPsdForm">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-2  d-flex align-items-center justify-content-end">
              <label class="float-right mb-0">{{ $Lang['system'] ?? '' }}</label>
            </div>
            <div class="col-md-5">
              <div class="form-group mb-0">
                <select class="form-control configoption_os_group selectpicker" data-style="btn-default" name="os_group"
                  onchange="dcimModuleReinstallOsGroup($(this))">
                  @foreach(($Detail['cloud_os_group'] ?? []) as $item)
                  <option
                    data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\ThemePresentation::osIcon(($item['name'] ?? null)) }}.svg' height='20'/>{{ e(($item['name'] ?? null)) }}"
                    value="{{ $item['id'] ?? '' }}">{{ $item['name'] ?? '' }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="col-md-5">
              <div class="form-group">
                <select class="form-control" name="os" data-os='{{ Js::encode($Detail['cloud_os'] ?? null) }}'
    @if($zjmfDcim ?? false)
        data-current-os="{{ $Detail['host_data']['os'] ?? '' }}"
        onchange="dcimModuleReinstallOs($(this), this.dataset.currentOs)"
    @endif
>
                  @foreach(($Detail['cloud_os'] ?? []) as $item)
                  <option value="{{ $item['id'] ?? '' }}" data-group="{{ $item['group'] ?? '' }}">{{ $item['name'] ?? '' }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </div>
          <div class="form-group row mb-0">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ $Lang['password'] ?? '' }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control getRebuildPsd" name="password">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice create_random_pass{{ ($zjmfDcim ?? false) ? ' pointer' : '' }}" onclick="create_random_pass()"></i>
            </div>
          </div>
          <label id="password-error-tip-rebuild" class="control-label error-tip ml-8" for="password"></label>
          <div class="row mt-3">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ $Lang['port'] ?? '' }}</label>
            <div class="col-md-5">
              <input type="text" class="form-control" name="port" value="22">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice module_reinstall_random_port"
                onclick="$('#dcimModuleReinstall input[name=\'port\']').val(parseInt(Math.random() * 65535))"></i>
            </div>
          </div>
          <div class="row" id="dcimModuleReinstallPart">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ $Lang['partition_type'] ?? '' }}</label>
            <div class="col-md-3">
              <div class="custom-control custom-radio">
                <input type="radio" class="custom-control-input" id="dcimModuleReinstallPart0" name="part_type"
                  onchange="showPartTypeConfirm('{!! Theme::jsFragment(($Detail['host_data']['os'] ?? null)) !!}')" value="0" checked="checked">
                <label class="custom-control-label" for="dcimModuleReinstallPart0">{{ $Lang['full_format'] ?? '' }}</label>
              </div>
            </div>
            <div class="col-md-3">
              <div class="custom-control custom-radio">
                <input type="radio" class="custom-control-input" id="dcimModuleReinstallPart1" name="part_type"
                  onchange="showPartTypeConfirm('{!! Theme::jsFragment(($Detail['host_data']['os'] ?? null)) !!}')" value="1">
                <label class="custom-control-label"
                  for="dcimModuleReinstallPart1">{{ $Lang['first_partition_formatting'] ?? '' }}</label>
              </div>
            </div>
            <div class="col-md-3">
              <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="dcimModuleReinstallHigh"
                  onchange="showDcimDisk()">
                <label class="custom-control-label" for="dcimModuleReinstallHigh">{{ $Lang['senior'] ?? '' }}</label>
              </div>
            </div>
          </div>
@if($zjmfDcim ?? false)
    @include('theme::partials.servicedetail.zjmfdcim-reinstall-options')
@else
    @include('theme::partials.servicedetail.dcim-reinstall-options')
@endif
          <div class="row" id="dcimModuleReinstallPartMsg" style="display:none;">
            <div class="col-md-2"></div>
            <div class="col-md-9">
              <div class="part_error"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-2"></div>
            <div class="col-md-9">
              <div id="dcimModuleReinstallMsg"></div>
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
        <button type="button" class="btn btn-primary submit disabled" style="cursor:not-allowed;"
          onclick="dcimModuleReinstall($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['determine'] ?? '' }}</button>
      </div>
    </div>
  </div>
</div>
