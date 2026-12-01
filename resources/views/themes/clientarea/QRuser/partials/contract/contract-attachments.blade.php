<!-- 模态框（Modal） -->
  <div class="modal fade" id="afcModal" tabindex="-1" role="dialog" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="popTitle"> 甲方信息管理</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="afcContent">
  <div class="afc-modal-tip">
请仔细核对您的甲方信息，合同签订后具有法律效益，请确认以下信息的真实性、完整性，公司名称对此不承担任何责任：
  </div>
  <form>
<div class="form-group d-j-a-center">
  <label for="paName" class="col-sm-3 control-label"><span class="red-color">*</span>甲方名称</label>
  <span style="margin-left: 26px;">
{{ $data['client_data']['companyname'] ?? '' }}  </span>
  <div class="col-sm-4" style="margin-left: auto;">
<span class="afc-update-name" data-toggle="popover" data-placement="top" data-trigger="hover"
  data-content="如需修改甲方名称，请重新进行实名认证"><a href="/verified">修改名称</a></span>
  </div>
</div>
<div class="form-group d-j-a-center">
  <label for="paAddress" class="col-sm-3 control-label"><span class="red-color">*</span>地址</label>
  <div class="col-sm-9">
<input type="text" value="{{ $data['client_data']['address1'] ?? '' }}" disabled class="form-control dis-input" id="paAddress" placeholder="">
  </div>
</div>
<div class="form-group d-j-a-center">
  <label for="paPhone" class="col-sm-3 control-label"><span class="red-color">*</span>联系电话</label>
  <div class="col-sm-9">
<input type="text" value="{{ $data['client_data']['phonenumber'] ?? '' }}" class="form-control dis-input" disabled id="paPhone" placeholder="">
  </div>
</div>
<div class="form-group d-j-a-center">
  <label for="paEmail" class="col-sm-3 control-label"><span class="red-color">*</span>电子邮箱</label>
  <div class="col-sm-9">
<input type="text" value="{{ $data['client_data']['email'] ?? '' }}" class="form-control dis-input" disabled id="paEmail"
  placeholder="">
  </div>
</div>
  </form>
</div>
<div class="modal-footer">
  <button id="afcCreateBtn" type="button" class="btn btn-primary">确认</button>
  <button id="afcUpdateBtn" type="button" class="btn btn-outline-light">修改</button>
  <!-- 保存/取消 -->
  <button id="afcSaveBtn" type="button" class="btn btn-primary display">保存</button>
  <button id="afcCancelBtn" type="button" class="btn btn-outline-light display">取消</button>
</div>
  </div>
</div>
  </div>
