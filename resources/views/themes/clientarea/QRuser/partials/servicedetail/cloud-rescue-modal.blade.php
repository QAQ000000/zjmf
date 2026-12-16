<!-- 魔方云救援系统弹窗 -->
<div class="modal fade" id="moduleDcimCloudRescue" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mt-0">救援系统</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="dcimcloudRescue">
                <div class="modal-body">

                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end"><span style="color: red;"> * </span>救援系统类型</label>
                        <div class="col-md-6">
                            <select class="form-control selectpicker" data-style="btn-default" name="system">
                                <option value="1">Windows</option>
                                <option value="2">Linux</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end"><span style="color: red;"> * </span>临时密码</label>
                        <div class="col-md-6">
                            <input type="text" class="form-control" name="temp_pass">
                        </div>
                        <div class="col-md-1 fs-18 d-flex align-items-center">
                            <i class="fas fa-dice create_random_pass pointer" onclick="create_random_pass()"></i>
                        </div>
                        <label id="cloud-rescue-password-error-tip" class="control-label error-tip" for="temp_pass"></label>
                    </div>
                    <div class="alert alert-danger" role="alert">
                        请妥善保存当前密码，该密码不会二次使用
                    </div>

                    <div id="moduleDcimCloudRescueForceDiv" style="display: none;">
                      <div class="alert alert-danger" role="alert">
                      当前操作需要实例在关机状态下进行<br>
                      为了避免数据丢失，实例将关机中断您的业务，请仔细确认。<br>
                      强制关机可能会导致数据丢失或文件系统损坏，您也可以主动关机后再进行操作。
                      </div>

                      <div class="form-group row mb-4">
                          <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end">强制关机</label>
                          <div class="col-md-6 pt-9">
                              <label>
                                  <input type="checkbox" class="mr-1" name="force">同意强制关机
                              </label>
                          </div>
                          <label class="control-label error-tip force-error-tip" for="force">请同意强制关机</label>
                      </div>
                    </div>
                </div>
                <input type="hidden" name="func" value="rescue_system">
                <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
                <button type="button" class="btn btn-primary submit" onclick="moduleDcimCloudRescue($(this))">{{ $Lang['determine'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
