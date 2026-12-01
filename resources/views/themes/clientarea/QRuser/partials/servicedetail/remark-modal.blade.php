@use('Illuminate\Support\Js', 'Js')

<!-- 服务器内页 修改备注 弹窗 -->
<div class="modal fade" id="modifyRemarkModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
	aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="exampleModalCenterTitle">{{ $Lang['modify_remarks'] ?? '' }}</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Close">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="modal-body">
				<form>
					<div class="form-group row">
						<label class="col-sm-2 col-form-label text-right">{{ $Lang['remarks'] ?? '' }}</label>
						<div class="col-sm-9">
							<div class="input-group">
								<input id="remarkInp" type="text" value="{{ $Detail['host_data']['remark'] ?? '' }}" class="form-control api_password"
									placeholder="{{ $Lang['please_input'] ?? '' }}" />
							</div>
						</div>
					</div>
				</form>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
				<button type="button" class="btn btn-primary" onclick="modifyRemarkSubmit({{ Js::encode(($themeQuery['id'] ?? null)) }})">{{ $Lang['determine'] ?? '' }}</button>
			</div>
		</div>
	</div>
</div>
