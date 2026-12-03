<!-- 已认证 -->
@if(($Verified['certifi_message']['status'] ?? null) == '1')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-0">
<div class="row">
<div class="mx-auto pb-5 col-sm-9 d-flex flex-column justify-content-center align-items-center">
<h3 class="mt-4"><i style="width:48px;" class="mdi mdi-check-circle-outline text-success display-4 mr-4"></i>{{ $Lang['certification_complete'] ?? '' }}</h3>
<span class="text-muet mt-2">{{ (($Verified['certifi_message']['type'] ?? null)=="certifi_person" || ($Verified['certifi_message']['show_type'] ?? null) == '1' ? ($Lang['congratulations'] ?? null) :($Lang['enterprisecongratulations'] ?? null) ?? null) }}</span>
  <div class="border-bottom pt-4"  style="width:60%;margin:0 auto;"></div>
  <h5 class="pt-4 font-weight-bold" style="margin-bottom: 20px;">会员信息</h5>
<div class="mt-4 text-center" style="width: 300px">
<p class="d-flex justify-content-between"><span>{{ $Lang['member_id'] ?? '' }}：</span><span>{{ $Verified['certifi_message']['auth_user_id'] ?? '' }}</span></p>
<p class="d-flex justify-content-between"><span>{{ $Lang['real_name'] ?? '' }}: </span><span>{{ $Verified['certifi_message']['auth_real_name'] ?? '' }}</span></p>
<p class="d-flex justify-content-between"><span>{{ $Lang['id_number'] ?? '' }}: </span><span>{{ $Verified['certifi_message']['auth_card_number'] ?? '' }}</span></p>
@if((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || (isset($Verified['certifi_message']['img_four']) && ($Verified['certifi_message']['img_four'] ?? null))))
<p class="d-flex justify-content-between"><span>{{ $Lang['certificate_picture'] ?? '' }}: </span><span>{{ ((($Verified['certifi_message']['img_one'] ?? null) && ($Verified['certifi_message']['img_two'] ?? null))) ? (($Lang['uploaded'] ?? null)) : (($Lang['not_uploaded'] ?? null)) }}</span></p>
@endif
<p class="d-flex justify-content-between"><span>{{ $Lang['authentication_type'] ?? '' }}: </span><span>{{ (($Verified['certifi_message']['type'] ?? null)=="certifi_person" || ($themeQuery['status'] ?? null) == 'closed' ? ($Lang['personal_certification'] ?? null) :($Lang['enterprise_certification'] ?? null) ?? null) }}</span></p>
</div>
@if(($Verified['certifi_message']['type'] ?? null) == 'certifi_person' || ($themeQuery['status'] ?? null) == 'closed')
<a id="#go-enterprises" href="verified?action=enterprises&step=info" class="btn btn-primary mt-5 mb-5">{{ $Lang['goto_enterprise_certification'] ?? '' }}</a>
@endif
</div>
</div>
</div>
</div>
</div>
<!-- 首页 -->
@elseif(($themeQuery['status'] ?? null) == 'home' || ($Verified['certifi_message']['status'] ?? null) == '0')
<div class="card">
<div class="card-body">
<div class="row justify-content-center">
<div class="col-md-10 col-sm-12">

<div class="verified_not_certified">
<div class="not_certified_title phonehide">
{{ $Lang['not_name_authentication'] ?? '' }}</div>
<div class="not_certified_text phonehide">
{{ $Lang['chinese_people_method'] ?? '' }}</div>
<div class="row">
<div class="col-xs-6 col-md-6">
<div class="type-item">
<div class="type-icon personal mb-4"></div>
<div class="type-title">{{ $Lang['personal_certification'] ?? '' }}</div>
<div class="type-desc">{{ $Lang['personal_card'] ?? '' }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ $Lang['automatic_audit_instant_pass'] ?? '' }}</li>
<li><i class="fas fa-check-circle"></i> {{ $Lang['upgrade_enterprise_user'] ?? '' }}</li>
</ul>
<a href="verified?action=personal&step=info" class="btn btn-primary btn-block waves-effect waves-light">{{ $Lang['certification_now'] ?? '' }}</a>
</div>
</div>
<div class="col-xs-6 col-md-6">
<div class="type-item">
<div class="type-icon enterprises mb-4"></div>
<div class="type-title">{{ $Lang['enterprise_certification'] ?? '' }}</div>
<div class="type-desc">{{ $Lang['business_license_corporation'] ?? '' }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ $Lang['automatic_audit_instant_pass'] ?? '' }}</li>
<li><i class="fas fa-check-circle"></i> {{ $Lang['application_enterprise_record'] ?? '' }}</li>
</ul>
<a href="verified?action=enterprises&step=info"
class="btn btn-primary btn-block waves-effect waves-light">{{ $Lang['certification_now'] ?? '' }}</a>
</div>
</div>
</div>
</div>

</div>
</div>
</div>
</div>
<!-- 未通过 -->
@elseif(($Verified['certifi_message']['status'] ?? null) == '2')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-5">
<div class="row">
<div class="mx-auto pt-4 pb-5 col-sm-9 border d-flex flex-column justify-content-center align-items-center">
<img class="mt-5" src="@themeAsset('assets_custom/img/Certification_fail.png')" alt="">
<h3 class="mt-4">{{ $Lang['authentication_failed'] ?? '' }}</h3>
<span class="text-muet mt-2">{{ $Lang['real_authentication_failed'] ?? '' }}</span>
<div class="mt-5 ">
<p>{{ $Lang['reasons_failure'] ?? '' }}：{{ $Verified['certifi_message']['auth_fail'] ?? '' }}</p>
</div>
  <div class="mt-5 mb-5">
  @if(!empty($PersonalCertifiStatus))
  <a href="verified?action=enterprises&step=info" style="min-width:80px;" id="resubmit" class="btn btn-primary">{{ $Lang['re_submit'] ?? '' }}</a>
  @else
  <a href="/verified?status=home" style="min-width:80px;" id="resubmit" class="btn btn-primary">{{ $Lang['re_submit'] ?? '' }}</a>
  @endif

<a href="/verified?status=closed" style="min-width:80px;border-color:#eaeaea;color:#adadad;" id="closedsubmit" class="btn btn-default ml-3">{{ $Lang['return'] ?? '' }}</a>
  </div>
</div>
</div>
</div>
</div>
</div>
<!-- 待审核 -->
@elseif(($Verified['certifi_message']['status'] ?? null) == '3' || ($Verified['plugin'] ?? null) == 'artificial')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-5">
<div class="row">
<div class="mx-auto pt-4 pb-5 col-sm-9 border d-flex flex-column justify-content-center align-items-center">
<img class="mt-5" src="@themeAsset('assets_custom/img/Certification_review.png')" alt="">
<h3 class="mt-4">{{ $Lang['under_review'] ?? '' }}</h3>
<span class="text-muet mt-2">{{ $Lang['wait_for'] ?? '' }}</span>
<div class="mt-5 mb-5">
<p>{{ $Lang['member_id'] ?? '' }}：{{ $Verified['certifi_message']['auth_user_id'] ?? '' }}</p>
<p>{{ $Lang['real_name'] ?? '' }}: {{ $Verified['certifi_message']['auth_real_name'] ?? '' }}</p>
<p>{{ $Lang['id_number'] ?? '' }}: {{ $Verified['certifi_message']['auth_card_number'] ?? '' }}</p>
@if((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || (isset($Verified['certifi_message']['img_four']) && ($Verified['certifi_message']['img_four'] ?? null))))
<p>{{ $Lang['certificate_picture'] ?? '' }}: {{ ((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || ($Verified['certifi_message']['img_four'] ?? null))) ? (($Lang['uploaded'] ?? null)) : (($Lang['not_uploaded'] ?? null)) }}</p>
@endif
<p>{{ $Lang['authentication_type'] ?? '' }}: {{ (($Verified['certifi_message']['type'] ?? null)=="certifi_person" ? ($Lang['personal_certification'] ?? null) :($Lang['enterprise_certification'] ?? null) ?? null) }}</p>
</div>
</div>
</div>
</div>
</div>
</div>
@endif
