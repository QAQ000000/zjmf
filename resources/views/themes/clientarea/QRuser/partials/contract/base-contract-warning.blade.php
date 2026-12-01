@use('Illuminate\Support\Js', 'Js')

<!-- 未签订基础合同>1弹框 -->
  <div class="modal fade" id="signModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="customTitle">请选择合同签订</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="signModalContent">
  @foreach(($data['bases'] ?? []) as $vco)
<div>
  <span>{{ $vco['name'] ?? '' }}</span>
  <span class="text-primary pointer" onclick="ljSign({{ Js::encode(($vco['id'] ?? null)) }})">立即签订</span>
</div>
  @endforeach
</div>
  </div>
</div>
  </div>
