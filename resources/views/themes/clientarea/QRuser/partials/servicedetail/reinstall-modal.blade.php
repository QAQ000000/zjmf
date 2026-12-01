@use('Illuminate\Support\Js', 'Js')

<!-- 重装系统弹窗 -->
<div class="modal fade" id="moduleReinstall" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mt-0">{{ $Lang['reinstall_system'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-2  d-flex align-items-center justify-content-end">
                            <label class="float-right mb-0">{{ $Lang['system'] ?? '' }}</label>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-0">

                                <select class="form-control configoption_os_group selectpicker" data-style="btn-default" name="os_group" onchange="moduleReinstallOsGroupChange($(this))">
                                  @foreach(($Detail['cloud_os_group'] ?? []) as $item)
                                    <option  data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\ThemePresentation::osIcon(($item['name'] ?? null)) }}.svg' height='20'/>{{ e(($item['name'] ?? null)) }}" value="{{ $item['id'] ?? '' }}">{{ $item['name'] ?? '' }}</option>
                                  @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <div class="form-group">
                                <select class="form-control" name="os" data-os='{{ (Js::encode(($Detail['cloud_os'] ?? null)) ?? null) }}'>
                                    @foreach(($Detail['cloud_os'] ?? []) as $item)


                                          <option value="{{ $item['id'] ?? '' }}" data-group="{{ $item['group'] ?? '' }}" @if(($item['group'] ?? null) != ($Detail['cloud_os_group'][0]['id'] ?? null))style="display:none;"@endif >{{ $item['name'] ?? '' }}</option>

                                    @endforeach

                                </select>

                            </div>
                        </div>
                    </div>
                    @if($Detail['reinstall_random_port'] ?? null)
                        <div class="form-group row">
                            <label for="horizontal-firstname-input" class="col-md-2 col-form-label d-flex justify-content-end">{{ $Lang['port'] ?? '' }}</label>
                            <div class="col-md-5">
                                <input type="text" class="form-control" name="port" value="22">
                            </div>
                            <div class="col-md-1 fs-18 d-flex align-items-center">
                                <i class="fas fa-dice module_reinstall_random_port" onclick="module_reinstall_random_port()"></i>
                            </div>
                        </div>
                    @endif
                    @if($Detail['reinstall_format_data_disk'] ?? null)
                    <div class="row">
                        <label class="col-md-2 col-form-label d-flex align-items-center justify-content-end" for="moduleReinstallFormatDataDisk">{{ $Lang['format_data_disk'] ?? '' }}</label>
                        <div class="custom-control custom-switch custom-switch-md mb-4 ml-2" dir="ltr">
                            <input type="checkbox" class="custom-control-input" id="moduleReinstallFormatDataDisk" name="format_data_disk" value="1">
                            <label class="custom-control-label" for="moduleReinstallFormatDataDisk"></label>
                        </div>
                    </div>
                    @endif
                    <div class="row">
                        <div class="col-md-3 offset-md-2 d-flex d-flex-cl justify-content-end">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="moduleReinstallConfirm" value="1" onchange="reinstallConfirm($(this))">
                                <label class="custom-control-label" for="moduleReinstallConfirm">{{ $Lang['finished_backup'] ?? '' }}</label>
                            </div>
                            <div class="reinstallAgreeCheckbox" id="reinstallAgreeCheckbox"></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-2"></div>
                        <div class="col-md-9">
                            <div id="moduleReinstallMsg"></div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="func" value="reinstall">
                <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
                <button type="button" class="btn btn-primary submit"  onclick="moduleReinstall($(this))">{{ $Lang['determine'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
