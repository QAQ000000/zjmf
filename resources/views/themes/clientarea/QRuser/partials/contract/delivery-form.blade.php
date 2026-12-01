<!-- 申请邮件弹窗 -->
  <div class="modal fade" id="applicationMailing" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="customTitle">纸质合同申请确认</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="applicationMailingContent">
  <div>电子合同效力等同于纸质合同，您可以直接在线下载打印合同使用，无需申请纸质合同。如业务一定需要纸质合同，请点击确定申请纸质盖章合同，我们将在10个工作日内为您邮寄。</div>
</div>
<div class="modal-footer">
  <button type="button" class="btn btn-primary" id="applicationMailingSub">确定</button>
  <button type="button" class="btn btn-outline-light" data-dismiss="modal">取消</button>
</div>
  </div>
</div>
  </div>

  <!-- 收件人信息 -->
  <div class="modal fade" id="recipientInfo" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="customTitle">收件人信息</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="recipientInfoContent">
  <div class="afc-modal-tip">
为确保您能收到邮寄的合同，请仔细核对您的收件信息：
  </div>
  <form>
<input type="hidden" value="{{ $data['address_client_data']['voucher']['id'] ?? '' }}" class="form-control" id="addressId" >
<div class="form-group d-j-a-center">
  <label for="addressName" class="col-sm-3 control-label">收件人姓名</label>
  <div class="col-sm-5">
<input type="text" value="{{ $data['address_client_data']['voucher']['username'] ?? '' }}" disabled class="form-control dis-input" id="addressName" placeholder="请输入收件人姓名">
  </div>
  <div class="col-sm-2 text-primary defualt-add-tag">默认地址</div>
  <div id="editAdreessBtn" class="col-sm-2 text-primary poitner">修改</div>
</div>
<div class="form-group d-j-a-center">
  <label for="addressPhone" class="col-sm-3 control-label">联系电话</label>
  <div class="col-sm-5">
<input type="text" value="{{ $data['address_client_data']['voucher']['phone'] ?? '' }}" class="form-control dis-input" disabled id="addressPhone" placeholder="请输入联系电话">
  </div>
  <div class="col-sm-2 text-primary"></div>
</div>
<div class="form-group d-j-a-center">
  <label for="addressAddress" class="col-sm-3 control-label">收件地址</label>
  <div class="col-sm-5">
<input type="text" value="{{ $data['address_client_data']['voucher']['detail'] ?? '' }}" class="form-control dis-input" disabled id="addressAddress"
  placeholder="请输入收件地址">
  </div>
</div>
  </form>
</div>
<div class="modal-footer">
  <button type="button" class="btn btn-primary" id="recipientInfoSub">保存并提交</button>
  <button type="button" class="btn btn-outline-light" data-dismiss="modal">取消</button>
</div>
  </div>
</div>
  </div>
