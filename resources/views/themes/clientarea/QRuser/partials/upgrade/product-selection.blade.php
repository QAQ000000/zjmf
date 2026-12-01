<form>
  <input type="hidden" style="display: none;" value="{{ $Token ?? '' }}" />
  <input type="hidden" style="display: none;" name="hid" value="{{ $themeQuery['id'] ?? '' }}" />

  <div class="offset-md-2 col-md-8">
@foreach(($UpgradeProduct['host'] ?? []) as $key=>$item)
<div class="flex-between row">
<div class="col-lg-6 custom-control custom-radio upgradeRadio" data-key="{{ $key ?? '' }}">
<input type="radio" id="upgradeRadio{{ $key ?? '' }}" name="pid" class="custom-control-input" @checked($key==0) value="{{ $item['pid'] ?? '' }}">
<label class="custom-control-label reset-label" for="upgradeRadio{{ $key ?? '' }}">{{ $item['host'] ?? '' }}</label>
</div>
<div class="col-lg-6">
<select class="form-control upgradeSelect{{ $key ?? '' }} w-100" class="second_type" name="billingcycle" {{ ($key>0) ? ('disabled') : '' }}>
@foreach(($item['cycle'] ?? []) as $sub_item)
<option value="{{ $sub_item['billingcycle'] ?? '' }}">初装费{{ $UpgradeProduct['currency']['prefix'] ?? '' }}{{ $sub_item['setup_fee'] ?? '' }},{{ $UpgradeProduct['currency']['prefix'] ?? '' }}{{ $sub_item['price'] ?? '' }}{{ $UpgradeProduct['currency']['suffix'] ?? '' }}/{{ $sub_item['billingcycle_zh'] ?? '' }}</option>
@endforeach
</select>
</div>
</div>
@endforeach
{{-- <table class="table table-nowrap table-centered mb-0">
<tbody>
@foreach(($UpgradeProduct['host'] ?? []) as $key=>$item)
<tr>
<td style="width: 60px;">
<div class="custom-control custom-radio mb-3 upgradeRadio" data-key="{{ $key ?? '' }}">
<input type="radio" id="upgradeRadio{{ $key ?? '' }}" name="pid" class="custom-control-input" @checked($key==0) value="{{ $item['pid'] ?? '' }}">
<label class="custom-control-label" for="upgradeRadio{{ $key ?? '' }}"></label>
</div>
</td>
<td>
<h5 class="text-truncate font-size-14 m-0">
<label class="reset-label" for="upgradeRadio{{ $key ?? '' }}">{{ $item['host'] ?? '' }}</label>
</h5>
</td>
<td>
<select class="form-control upgradeSelect{{ $key ?? '' }}" class="second_type" name="billingcycle" {{ ($key>0) ? ('disabled') : '' }}>
  @foreach(($item['cycle'] ?? []) as $sub_item)
  <option value="{{ $sub_item['billingcycle'] ?? '' }}">初装费{{ $UpgradeProduct['currency']['prefix'] ?? '' }}{{ $sub_item['setup_fee'] ?? '' }},{{ $UpgradeProduct['currency']['prefix'] ?? '' }}{{ $sub_item['price'] ?? '' }}{{ $UpgradeProduct['currency']['suffix'] ?? '' }}/{{ $sub_item['billingcycle_zh'] ?? '' }}</option>
  @endforeach
</select>
</td>
</tr>
@endforeach
</tbody>
</table> --}}
  </div>
</form>
<div class="modal-footer">
<button type="button" class="btn btn-primary waves-effect waves-light submit">下一步</button>
<button type="button" class="btn btn-secondary waves-effect" data-dismiss="modal">返回</button>
</div>


@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-product-submit', 'qrScriptConfig' => [
    'id' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
]])
