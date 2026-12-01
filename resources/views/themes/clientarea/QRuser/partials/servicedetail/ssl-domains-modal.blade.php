<!-- ip弹窗 -->
  <div class="modal fade" id="sslIPdialog" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title">IP地址</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body">
  <div id="ipDiv">

  @if((($Detail['host_data']['certssl_orderinfo']['domainNames'] ?? null)))
  @foreach(($Detail['host_data']['certssl_orderinfo']['domainNames_arr'] ?? []) as $k => $v)
  <p>{{ $v ?? '' }}</p>
  @endforeach
  @endif

  </div>
</div>

<div class="modal-footer">
  <button type="button" class="btn btn-outline-light" data-dismiss="modal">取消</button>
  <button type="button" class="btn btn-primary mr-2" >确定</button>
</div>
  </div>
</div>
  </div>
