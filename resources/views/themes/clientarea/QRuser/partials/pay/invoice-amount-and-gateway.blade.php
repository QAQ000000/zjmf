@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

<input type="hidden" value="{{ $Token ?? '' }}" />
<div class="pay-body">

<h4 class="pay-title">
@if(($Action ?? null)=='recharge')
充值账单
@elseif(($Pay['PayStatus'] ?? null) !=='Paid')
总价{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['total'] ?? '' }}，还需支付：
<!-- @if(($Pay['use_credit_limit'] ?? null))
，还需支付：
@else
@if(($Pay['deduction'] ?? null))
，还需支付：
@endif
@endif -->
@endif
</h4>
  @if(($Pay['pay_html']['type'] ?? null)=='url')
<h2 style="margin-top:10px">
{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['total'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</h2>
 @endif
<!-- <div class="pay-amount">{{ $Pay['total_desc'] ?? '' }}</div> -->
@if(($Pay['use_credit_limit'] ?? null))
<!-- <div class="btn-group">
<button type="button" class="btn btn-primary active">信用额支付</button>
@if(($Pay['action'] ?? null) == 'viewbilling')
<a href="/viewbilling?id={{ $Pay['invoiceid'] ?? '' }}&use_credit_limit=0" class="btn btn-default active" role="button">现金支付</a>
@else
<a href="javascript: payamount({{ Js::encode(($Pay['invoiceid'] ?? null)) }},0);" class="btn btn-default active" role="button">现金支付</a>
@endif
</div> -->
<div class="pay-area">
<div id="pay-type">

@if(($Pay['pay_html']['type'] ?? null)=='url')
<a href="" target="_blank" id="canvas"></a>
@elseif(($Pay['pay_html']['type'] ?? null)=='insert'&&($Pay['PayStatus'] ?? null)!='Paid')
<object data="{{ Theme::url($Pay['pay_html']['data'] ?? null, false) }}" style="width: 200px; height: 210px;"></object>
@elseif(($Pay['pay_html']['type'] ?? null)=='jump')
<div class="pay-text"><p>请在新页面进行支付<br/>如跳转失败，请点击<a href="{{ Theme::url(($Pay['pay_html']['data'] ?? null), false) }}">去支付</a></p></div>
<div class="pay-tools" style="margin-top:10px">
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@elseif(($Pay['pay_html']['type'] ?? null)=='html')

<div class="add-html">{!! Theme::installedPluginHtml($Pay['pay_html']['data'] ?? '') !!}</div>
<div class="pay-tools" style="margin-top:10px">
{{--@if($Action!='recharge')
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
@endif--}}
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif

</div>

@if(($Pay['PayStatus'] ?? null)!='Paid')
<div class="par_balance">
<img src="@themeAsset('assets/images/xinyong-bg.png')" alt="">
<span class="balance_money" style="color:#1676FE"> {{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['total'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</span>
</div>
@endif
<!-- 支付成功遮罩层 -->
<div class="pay_area_mask" >
<img src="@themeAsset('assets/images/paySuccess.svg')" alt="" width="100px">
<h4>支付成功</h4>
</div>
</div>
@else
<div class="pay-area">
<div id="pay-type">

@if(($Pay['pay_html']['type'] ?? null)=='url')
<a href="" target="_blank" id="canvas"></a>
<div class="pay-tools" style="margin-top:10px">
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@elseif(($Pay['pay_html']['type'] ?? null)=='insert'&&($Pay['PayStatus'] ?? null)!='Paid')
<object data="{{ Theme::url($Pay['pay_html']['data'] ?? null, false) }}" style="width: 200px; height: 210px;"></object>
<div class="pay-tools" style="margin-top:10px">
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@elseif(($Pay['pay_html']['type'] ?? null)=='jump')
<div class="pay-text"><p>请在新页面进行支付<br/>如跳转失败，请点击<a href="{{ Theme::url(($Pay['pay_html']['data'] ?? null), false) }}">去支付</a></p></div>
<div class="pay-tools" style="margin-top:10px">
{{--@if($Action!='recharge')
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
@endif--}}
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@elseif(($Pay['pay_html']['type'] ?? null)=='html')
<div class="add-html">{!! Theme::installedPluginHtml($Pay['pay_html']['data'] ?? '') !!}</div>
<div class="pay-tools" style="margin-top:10px">
{{--@if($Action!='recharge')
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
@endif--}}
<select class="form-control select-pay" >
@foreach(($Pay['gateway_list'] ?? []) as $item)
<option value="{{ $item['name'] ?? '' }}" @selected(($item['name'] ?? null)==($Pay['payment'] ?? null))>{{ $item['title'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif

</div>
@if(($Pay['PayStatus'] ?? null)!='Paid')
@if(($Pay['use_credit'] ?? null)==1&&($Pay['credit_enough'] ?? null)==1)
<div class="par_balance">
<img src="@themeAsset('assets/images/xianjin-bg.png')" alt="">
<span class="balance_money"> {{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['total'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</span>
</div>
@endif
@endif

<!-- 支付成功遮罩层 -->
<div class="pay_area_mask" >
<img src="@themeAsset('assets/images/paySuccess.svg')" alt="" width="100px">
<h4>支付成功</h4>
</div>
</div>
@if(($Pay['use_credit_limit'] ?? null) == 1)

@endif
@endif
</div>
