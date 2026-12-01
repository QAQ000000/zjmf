<!-- 签名弹窗 -->
  <div class="modal fade" id="autographDialog" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="customTitle">请签字</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="deleteContractContent">
  <div id="signature"></div>
</div>
<div class="modal-footer">
  <button type="button" class="btn btn-primary w-40" onclick="jSignatureTest()">生成签名</button>
  <button type="button" class="btn btn-outline-light" onclick="reset()">重置签名</button>
</div>
  </div>
</div>
  </div>
  </div>
</div>
