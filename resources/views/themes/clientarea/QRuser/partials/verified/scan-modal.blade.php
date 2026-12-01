<!-- getModal 自定义body弹窗 -->
<div class="modal fade" id="customModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="customTitle">{{ $Lang['alipay_scan_code_real_name_authentication'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body" id="customBody">

</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
<button type="button" class="btn btn-primary" id="customSureBtn">{{ $Lang['determine'] ?? '' }}</button>
</div>
</div>
</div>
<!-- </div> -->
