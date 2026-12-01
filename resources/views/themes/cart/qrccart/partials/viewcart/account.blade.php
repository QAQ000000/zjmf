<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">{{ $Lang['dear_customers'] ?? '' }}：</span>
@if(($Userinfo['user']['username'] ?? null))
{{ $Userinfo['user']['username'] ?? '' }}@else
{{ $Userinfo['user']['email'] ?? '' }}@endif
,{{ $Lang['hello'] ?? '' }}!
</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">手机： </span>
{{ (($Userinfo['user']['phonenumber'] ?? null)) ? (' ') . (($Userinfo['user']['phonenumber'] ?? null)) . (' ') : (' - ') }}</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">邮箱： </span>
{{ (($Userinfo['user']['email'] ?? null)) ? (' ') . (($Userinfo['user']['email'] ?? null)) . (' ') : (' - ') }}</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">地址： </span>
{{ (($Userinfo['user']['address1'] ?? null)) ? (' ') . (($Userinfo['user']['address1'] ?? null)) . (' ') : (' - ') }}</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">销售： </span>
{{ (($Userinfo['sale_name'] ?? null)) ? (' ') . (($Userinfo['sale_name'] ?? null)) . (' ') : (' - ') }}</div>
