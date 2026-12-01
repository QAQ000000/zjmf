@use('Illuminate\Support\Js', 'Js')

<!-- 修改备注弹窗 -->
  <div class="modal fade" id="sslOrderRemark" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title">修改备注</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body">
  <form id="sslOrderRemarkForm" class="needs-validation" novalidate>
<div class="form-group row">
  <label class="col-sm-3 col-form-label label-text-right">备注</label>
  <div class="col-sm-8">
<input type="textarea" class="form-control" id="sslOrderRemarkInput" value='{{ $Detail['host_data']['remark'] ?? '' }}' placeholder="请输入备注" required />
  </div>
</div>
  </form>
</div>

<div class="modal-footer">
  <button type="button" class="btn btn-outline-light" data-dismiss="modal">取消</button>
  <button type="button" class="btn btn-primary mr-2" id="modifyNotesSubmit" onclick="editSubmit({{ Js::encode(($Detail['host_data']['id'] ?? null)) }})">确定</button>
</div>
  </div>
</div>
  </div>
