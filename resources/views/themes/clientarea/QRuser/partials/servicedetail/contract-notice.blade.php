@use('App\Services\Theme\ThemeOutput', 'Theme')

<!-- 合同蒙层 -->
@if(!empty($ForceContract))
<div class="contract_mc"></div>
<div class="modal" style="display: block;z-index:999999;width: 100%">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title">合同签订提示</h5>
			</div>
			<div class="modal-body">
                <span>该产品需要签订, 请 @if(($ForceContract['base'] ?? null) || ($ForceContract['has_contract'] ?? null))<a href="/contract">前往签订</a>@else<a href="/contracthost?keywords={{ $Detail['host_data']['id'] ?? '' }}">前往签订</a>@endif
                    @if($ForceContract['force'] ?? null)，逾期{{ $ForceContract['suspended'] ?? '' }}天未签订会{{ (($ForceContract['suspended_type'] ?? null)=='suspended') ? ('暂停产品服务') : ('无法访问产品内页') }}</span>
                @endif
			</div>
			<div class="modal-footer">
                @if(($ForceContract['base'] ?? null) || ($ForceContract['has_contract'] ?? null))
                    <button type="button" class="btn btn-primary" onclick="javascript: location.href='/contract'">确定</button>
                @else
                    <button type="button" class="btn btn-primary" onclick="javascript: location.href='/contracthost?keywords={!! Theme::jsFragment(($Detail['host_data']['id'] ?? null)) !!}'">确定</button>
                @endif
                @if(($ForceContract['regdated'] ?? null) == 0 || ($ForceContract['force'] ?? null) == 0)
				<button type="button" class="btn btn-outline-light qd_cancel">取消</button>
                @endif
			</div>
		</div>
	</div>
</div>
@endif
