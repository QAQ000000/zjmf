@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.paymodal')
@include('theme::includes.tablestyle')
@include('theme::includes.pop')
<style>
.main-content {
    overflow: visible!important;
}
</style>

<div class="card">
<div class="card-body">
<div class="table-container">
@include('theme::partials.service-list-filters', ['sslList' => true])
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col width="50px">
<col>
<col>
<col>
<col>
<col>
<col>
<col width="8%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="checkbox">
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" name="headCheckbox" class="custom-control-input" id="customCheck">
<label class="custom-control-label" for="customCheck"></label>
</div>
</th>
<th class="pointer" prop="domainstatus">
<span>{{ $Lang['state'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>证书名称</th>

<th>证书类型</th>
<th>域名</th>
<th class="pointer" prop="nextduedate">
<span>{{ $Lang['due_date'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>

<th>{{ $Lang['remarks'] ?? '' }}</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody id="serviceTbody">
@if(($Service['list'] ?? null))
@foreach(($Service['list'] ?? []) as $list)
<tr>
<td>
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input row-checkbox" id="customCheck{{ $list['id'] ?? '' }}"
   data-status="{{ $list['domainstatus'] ?? '' }}">
<label class="custom-control-label" for="customCheck{{ $list['id'] ?? '' }}"></label>
</div>
</td>
<td style="position:relative">

<div class="dots" id="service{{ $list['id'] ?? '' }}" style="display:none" data-toggle="tooltip" data-placement="top"
 title="{{ $Lang['please_wait_a_moment'] ?? '' }}..." data-host-id="{{ $list['id'] ?? '' }}" onclick="getSingleStatus(this.dataset.hostId)">

</div>

<span class="badge badge-pill font-size-12
status-{{ strtolower((string)($list['domainstatus'] ?? null)) }}"">{{ (($Service['domainstatus'][($list['domainstatus'] ?? null)]['name'] ?? null) ?? null) }}</span>
</td>
<td>
<a href=" servicedetail?id={{ $list['id'] ?? '' }}" class="text-dark">
<strong>{{ $list['productname'] ?? '' }}</strong>
</a><br />
<small class="text-muted">{{ $list['domain'] ?? '' }}</small>
</td>

<td>
<span class="badge badge-pill font-size-12" style="padding:0">{{ (($list['certssl_cert_type'] ?? null) ?? '-' ?? null) }}</span>
</td>
<td>
@if((($list['domainNames_arr'] ?? null)))
<span data-toggle="popover" data-trigger="hover" title="" data-html="true" data-content="

@foreach(($list['domainNames_arr'] ?? []) as $kd => $vd)
<div>{{ e(($vd ?? null)) }}</div>
@endforeach
" data-original-title="">
<span class="badge badge-pill font-size-12" style="padding:0">
{{ (($list['used_domainNames'] ?? null) ?? '-' ?? null) }}({{ (count(($list['domainNames_arr'] ?? null)) ?? null) }})
</span>
</span>
@endif

@if((!($list['domainNames_arr'] ?? null)))
<span class="badge badge-pill font-size-12" style="padding:0">
{{ (($list['used_domainNames'] ?? null) ?? '-' ?? null) }}</span>
@endif

</td>
<td>
<span class="badge badge-pill font-size-12" style="padding:0">{{ (($list['cycle_desc'] ?? null) ?? '-' ?? null) }}</span>
</td>

<td>{{ (($list['notes'] ?? null)) ? (($list['notes'] ?? null)) : ('-') }}<i class="bx bx-edit-alt pointer text-primary"
   data-host-id="{!! Theme::attribute(($list['id'] ?? null)) !!}" data-note="{!! Theme::attribute(($list['notes'] ?? null)) !!}" onclick="editNotesHandleClick(this.dataset.hostId, this.dataset.note)"></i>
</td>
<td>
<a href="servicedetail?id={{ $list['id'] ?? '' }}" class="btn btn-sm btn-primary w-xs">查看</a>
@if(($list['domainstatus'] ?? null) == 'Pending')
<!-- 去付款 -->
<a href="#" class="btn btn-sm btn-primary w-xs" onclick="payamount({{ Js::encode(($list['invoice_id'] ?? null)) }})">去付款</a>
@endif
@if(($list['domainstatus'] ?? null) == 'Active')
<!-- 签发-->
<a href="#" class="btn btn-sm btn-primary w-xs issueCertBtn" data-hostid="{{ $list['id'] ?? '' }}">签发</a>
@endif
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools">

</div>
@include('theme::partials.service-list-pagination')
</div>
</div>
</div>
</div>
<!-- 签发 -->
  <div class="modal fade" id="sslIssue" tabindex="-1" role="dialog" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="IssueTitle"> 申请签发</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="sslIssueContent">
  <div class="sslIssueDiv">
<form id="issus_form">
  <div class="row">
<div class="col-sm-6">
<div class="form-group d-j-a-center">
  <label for="IssueDomain" class="col-sm-3 red_label control-label label-text-right">签发域名</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" id="IssueDomain" name="used_domainNames" placeholder="请输入签发域名">
  </div>
</div>
<div class="form-group d-j-a-center" id="issueDomainTow" style="">
  <label for="IssueDomainTow" class="col-sm-3 control-label label-text-right"></label>
  <div class="col-sm-9">
<textarea class="form-control" rows="5" name="domainNames" id='domainVerification' placeholder="不同域名或公网 IP 地址之间请使用换行符隔开，我们支持以下格式：
idcsmart.com
*.idcsmart.com"></textarea>
  <div style="position: absolute;bottom: 5px;right: 30px;">
  <span id="currentNum">0</span>/<span id="domainNum">0</span>
</div>
  </div>
</div>


<div class="form-group d-j-a-center">
  <label for="issueCsr" class="col-sm-3 red_label control-label label-text-right">CSR</label>
  <div class="col-sm-9">
<div class="issueCsrDiv" style="display: flex;align-items: center;">
  <div>
<input type="radio" name="is_csr" id="issueCsrRadios1" value="0" checked> <span>自动生成</span>
  </div>
  <div>
<input type="radio" name="is_csr" id="issueCsrRadios2"  value="1"> <span>自行上传</span>
  </div>
</div>
  </div>
</div>
<div class="form-group d-j-a-center" id="RadioTextarea" style="display: none">
  <label for="issueCsr" class="col-sm-3 control-label"></label>
  <div class="col-sm-9">
<textarea class="form-control" rows="3" name="csr_text" id="algorithmTips"></textarea>
  </div>
</div>
</div>
<div class="col-sm-6">
<div class="form-group d-j-a-center">
  <div class="col-sm-8">
<!-- 域名验证 -->
  </div>
  <div class="col-sm-4">

  </div>
</div>
</div>
  </div>
  <div style="font-weight: bold;margin-bottom: 5px;padding-left:28px;" id="issueseniorDivTitle">其他信息</div>
  <div class="row" id="issueseniorDiv">
<div class="col-sm-12">
  <div style="margin-bottom: 10px;padding-left: 28px;">联系人信息</div>
  <div class="row verificationDiv">
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueLastname" class="col-sm-3 control-label label-text-right">姓</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($certifi_log['lastname'] ?? null) ?? '' ?? null) }}" class="form-control" name="lastname" id="issueLastname" placeholder="请输入姓">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueName" class="col-sm-3 control-label label-text-right">名</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($certifi_log['firstname'] ?? null) ?? '' ?? null) }}" class="form-control" name="firstname" id="issueName" placeholder="请输入名">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePosition" class="col-sm-3 control-label label-text-right">职位</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" name="position" id="issuePosition" placeholder="请输入职位">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueEmail" class="col-sm-3 control-label label-text-right">邮箱</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" name="email" id="issueEmail" placeholder="请输入邮箱">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePhone" class="col-sm-3 control-label label-text-right">电话</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" name="telephone" id="issuePhone" placeholder="请输入电话">
  </div>
</div>
  </div>
</div>
<div class="col-sm-12 company-box">
  <div style="margin-bottom: 10px;padding-left: 28px;">企业信息</div>
  <div class="row verificationDiv_t">
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCorporatename" class="col-sm-3 redStar control-label label-text-right">公司名称</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($certifi_log['orgName'] ?? null) ?? '' ?? null) }}" class="form-control" name="orgName" id="issueCorporatename" placeholder="请输入公司名称">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCorporatephone" class="col-sm-3 redStar control-label label-text-right">公司电话</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" id="issueCorporatephone" name="company_phone" placeholder="请输入公司名称">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCreditCode" class="col-sm-3 redStar control-label label-text-right">信用代码</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($certifi_log['creditCode'] ?? null) ?? '' ?? null) }}" class="form-control" name="creditCode" id="issueCreditCode" placeholder="请输入信用代码">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCountry" class="col-sm-3 redStar control-label label-text-right">国家</label>
  <div class="col-sm-9">
<select class="form-control" id="issueCountry" name="country">
  @foreach(($iso_arr ?? []) as $key => $val)
  <option value="{{ $val['iso'] ?? '' }}" {{ ((($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  >{{ $val['name_zh'] ?? '' }}({{ $val['iso'] ?? '' }})</option>
  @endforeach
</select>
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueProvince" class="col-sm-3 redStar control-label label-text-right">省份</label>
  <div class="col-sm-9">
  <input type="text" value="" class="form-control" name="province" id="issueCreditCode" placeholder="请输入省份">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCity" class="col-sm-3 redStar control-label label-text-right">城市</label>
  <div class="col-sm-9">
  <input type="text" value="" class="form-control" name="locality" id="issueCreditCode" placeholder="请输入城市">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCompanyaddress" class="col-sm-3 redStar control-label label-text-right">公司地址</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" id="issueCompanyaddress" name="address" placeholder="请输入公司地址">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePostalCode" class="col-sm-3 redStar control-label label-text-right">邮政编码</label>
  <div class="col-sm-9">
  <input type="text" value="" class="form-control" id="issuePostalCode" placeholder="请输入邮政编码" name="postalCode">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCountryRegistration" class="col-sm-3 redStar control-label label-text-right">注册国家</label>
  <div class="col-sm-9">
  <select class="form-control" id="issueCountry" name="joiCountry">
  @foreach(($iso_arr ?? []) as $key => $val)
  <option value="{{ $val['iso'] ?? '' }}" {{ ((($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  >{{ $val['name_zh'] ?? '' }}({{ $val['iso'] ?? '' }})</option>
  @endforeach
  </select>
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredProvince" class="col-sm-3 redStar control-label label-text-right">注册省份</label>
  <div class="col-sm-9">
  <input type="text" value="" class="form-control" name="joiProvince" id="issueCreditCode" placeholder="请输入注册省份">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredCity" class="col-sm-3 redStar control-label label-text-right">注册城市</label>
  <div class="col-sm-9">
  <input type="text" value="" class="form-control" name="joiLocality" id="issueCreditCode" placeholder="请输入注册城市">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredAddress" class="col-sm-3 redStar control-label label-text-right">注册地址</label>
  <div class="col-sm-9">
<input type="text" value="" class="form-control" id="issueRegisteredAddress" placeholder="请输入注册地址" name="registryAddr">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueDateRegistration" class="col-sm-3 redStar control-label label-text-right">注册日期</label>
  <div class="col-sm-9">
<input type="date" value="" class="form-control" id="issueDateRegistration" placeholder="请输入注册日期" name="dateOfIncorporation">
  </div>
</div>
  </div>
</div>
  </div>
<input type="hidden" name="id" value="">
<input type="hidden" name="func" value="issue">
 </form>
  </div>
</div>
<div class="modal-footer">
  <button id="issueApply" type="button" class="btn btn-primary" style="width:80px;">提交</button>
  <button id="issueApplyCancel" type="button" class="btn btn-outline-light" style="width:80px;"  data-dismiss="modal">取消</button>
</div>
  </div>
</div>
  </div>

<style>
.dots {
cursor: pointer;
width: 15px;
height: 15px;
border-radius: 50%;
border: 1px solid #fff;
position: absolute;
top: 6px;
left: 6px;
}

.on_color {
background-color: #3fbf70;
}

.ing_color {
background-color: #f5f5f5;
}

.off_color {
background-color: #e31519;
}

.unknown_color {
background-color: #c0c0c0;
}

.error_color {
background-color: #959799;
}

.not_support_color {
background-color: #2d2d2d;
}

#showDomain{
  color:#426dff;display: flex;align-items: center;
}
#showDomain span:first-child {
  display: inline-block;font-size: 24px;width: 26px;height: 26px;border: 1px solid #426dff;line-height: 22px;text-align: center;border-radius: 50%;
}
#showDomain span:last-child{
  margin-left: 5px;
}
#hideDomain{
  display: none;
  color:#999999;align-items: center;
}
#hideDomain span:first-child{
  display: inline-block;font-size: 24px;width: 26px;height: 26px;border: 1px solid #999999;line-height: 22px;text-align: center;border-radius: 50%;
}
#hideDomain span:last-child{
  margin-left: 5px;
}
@media screen and (max-width: 768px) {
  .sslStatus {
height: 100% !important;
  }
  .sslStatusOne{
  padding: 0px;
  }
  .sslStatusOnedivTwo{
padding-right:0px !important;
  }
  .ssl_operations{
  text-align: left !important;
  }
  .ssl_domain{
  margin: 15px 0px;
  }
  .ssl_detailDiv>div{
padding-left: 0px !important;
}
  .d-j-a-center-operation{
display: block !important;
  }
  .td_width{
max-width: auto !important;
min-width: auto !important;
  }
  .label-text-right{
text-align: left !important;
  }
  .sslIssueDiv{
height: auto !important;
  }
}
.ssl_orderDetail{
display: flex;
}
.ssl_orderDetail>label{
color: #999999;
max-width: 100px;
min-width: 100px;
text-align: right;
}
.ssl_detailDiv>div{
padding-left: 20px;
}

.stepDiv{
margin:30px 15px;

}
.step{
padding: 5px 25px 30px;
border-left: 1px solid #EFEFFF;
position: relative;
}
.step>.yuan{
width: 30px;
height: 30px;
border-radius: 50%;
text-align: center;
line-height: 28px;
left: -15px;
border:1px solid;
top: 0px;
position: absolute;
}
.stepContent_text{
margin:10px 0px;
}
.stepNoborder{
border-color: #fff;
}
.ssl-dialog-tip>div{
color: #006EFF;
height: 32px;
display: flex;
align-items: center;
background: #F3F8FF;
opacity: 1;
}
.ssl-more-operations li a{
  color: #212529;
  padding: .35rem 0.5rem;
}
.d-j-a-center {
  display: flex;
  justify-content: center;
  align-items: center;
  flex-flow: wrap;
}
.verification-method{
  display: flex;
  width: 60%;
}
.verification-method>div{
  width:50%;height: 34px;border:1px solid #D1D6DD;
  text-align: center;
  line-height: 32px;
  font-size: 12px;
}
.verification-method>div:first-child{
  border-radius: 3px 0px 0px 3px;
}
.verification-method>div:last-child{
  border-radius: 0px 3px 3px 0px;
  border-left: 0px;
}
.poitner {
  cursor: pointer;
}
.v-active{
  background: #6064FF;
  color: #fff;
}
.d-j-a-center-operation{
  display: flex;
}
#v-operation-text{
  margin-bottom: 20px;
  background: #eff2f7;
  padding: 5px 0px;
  font-weight: bold;
}
#v-operation-text-two{
  margin-bottom: 20px;
  background: #eff2f7;
  padding: 5px 0px;
  font-weight: bold;
}
.td_width{
  max-width: 200px;
  min-width: 200px;
  text-align: center;
}
#file-table{
  display: none;
}
.issueCsrDiv{
  display: flex;
  align-items: center;
}
.issueCsrDiv >div{
  display: flex;
  align-items: center;
}
.issueCsrDiv >div>span{
  margin-left: 10px;
}
.issueCsrDiv >div>input{
  width: 16px;
  height: 16px;
}
.issueCsrDiv div:last-child{
  margin-left: 20px;
}
.issueContactsDiv{
  display: flex;
  align-items: center;
}
.issueContactsDiv>input{
  width: 16px;
  height: 16px;
}
.verificationDiv .d-j-a-center>label:before{
  content: '*';
  color: red;
}
.redStar:before{
  content: '*';
  color: red;
}
.red_label:before{
  content: '*';
  color: red;
}
.label-text-right{
  text-align: right;
}
.sslIssueDiv{
  overflow-y: auto;
  height: 450px;
  overflow-x: hidden;
}
/* ssl证书待验证 */
.status-verifiy_active{
color: #fff;
background-color: #fca426 !important;
border-color: #fca426 !important;
padding: 5px 10px !important;
}
/* ssl证书即将过期 */
.status-overdue_active{
color: #fff;
background-color: #6064FF !important;
border-color: #6064FF !important;
padding: 5px 10px !important;
}
/* ssl证书已签发 */
.status-issue_active{
color: #fff;
background-color: #3FBF70 !important;
border-color: #3FBF70 !important;
padding: 5px 10px !important;
}
/* ssl证书未付款 */
.status-pending{
  color: #fff;
  background-color: #EE6161 !important;
  border-color: #EE6161 !important;
  padding: 5px 10px !important;
}
/* ssl证书未使用 */
.status-active{
  color: #fff;
  background-color: #67A4FF !important;
  border-color: #67A4FF !important;
  padding: 5px 10px !important;
}
</style>

@include('theme::partials.service-list-notes')

<script>
$("#domainVerification").on('blur', function () {
  let verificationText=''
  var arrtwo=[]
  var arr=$(this).val().split("\n").map(item =>{
if(item.replace(/\s+/g,"") != '') arrtwo.push(item)
  })
  var ary=arrtwo
  var nary=ary.sort();
  for(var i=0;i<ary.length;i++){
if (nary[i]==nary[i+1]){
  // alert("数组重复内容："+nary[i]);
  verificationText+=` ${nary[i]},`
}
  }
  $('#currentNum').text(arrtwo.length)
  if($('#domainNum').text() == arrtwo.length){
$(this).removeClass('borderRed')
  }else{
$(this).addClass('borderRed')
  }
  if(verificationText!='') toastr.error(verificationText.slice(0,verificationText.length-1)+'域名重复');
})
let isCompanyInfo = 0


$('.sslIncompleteStep button').attr('disabled', true);
$('.sslCompletedStep button').attr('disabled', true)
// 签发提交
$('#issueApply').click(function(){
let _that= $(this)
let text= $(this).text()
$(this).html('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"  style="color:#fff;"></i>' + text)
$.ajax({
url: '/provision/sslCertFunc'
,data: $('#issus_form').serialize()
,type:'post'
,dataType: 'json'
,success: function(e){
_that.html(text)
if(e.status != 200)
{ 
toastr.error(e.msg);
return false;
}
toastr.success(e.msg);
setTimeout(function () {
location.reload();
}, 2000)
}
})

})
$('.issueCertBtn').click(function () {
let _that= $(this)
let text= $(this).text()
$(this).html('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"  style="color:#fff;"></i>' + text)
var hostid = $(this).data('hostid');
  issueBeforeCheckInfo(function (e) {
  _that.html(text)
  if(e.status != 200)
  {
  toastr.error(e.msg);
  return false;
  }
  // 企业信息是否必填
  var is_companyInfo = e.data.is_companyInfo
  isCompanyInfo = e.data.is_companyInfo
  for(let item of $('.verificationDiv_t')[0].children){
 if(is_companyInfo == 0){
   item.children[0].classList.remove("redStar");
 }else{
   item.children[0].classList.add("redStar");
 }
  }

  if(is_companyInfo == 0)
  {
  $('.company-box').hide();
  }
  // csr提示信息
  var algorithm_tips = e.data.algorithm_tips
  if(algorithm_tips!=''){
  $('#algorithmTips')[0].placeholder=algorithm_tips
  }else{
  $('#algorithmTips')[0].placeholder=''
  }
  $('input[name="id"]').val(hostid);
  if(e.data.flex_num == 1)
  {
  $('#issueDomainTow').hide()
  }
  if(e.data.flex_num > 1)
  {
  $('#issueDomainTow').show()
  }
  $('#domainNum').text(e.data.flex_num - 1)
  var arrtwo=[]
  var arr=$("#domainVerification").val().split("\n").map(item =>{
if(item.replace(/\s+/g,"") != '') arrtwo.push(item)
  })
  $('#currentNum').text(arrtwo.length)
  $('#sslIssue').modal('show');
  }, hostid)
  });
function issueBeforeCheckInfo(fun, hostid)
  {
  $.ajax({
  url: '/provision/sslCertFunc'
  ,data: {id:hostid, func:'issueBeforeCheckInfo'}
  ,type: 'post'
  ,dataType: 'json'
  ,success: function (e) {
  fun(e)
  }
  })
  }
   //csr 操作
  $("#issueCsrRadios2").on('change', function () {
  $('#RadioTextarea').show()

  })
  $("#issueCsrRadios1").on('change', function () {
  $('#RadioTextarea').hide()
  })

  //输入姓 验证
  $("#issueLastname").on('blur', function () {
var dom = $("#issueLastname")[0]
if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
} else {
dom.classList.remove("is-invalid");

}
  })
  //输入 名验证
  $("#issueName").on('blur', function () {
var dom = $("#issueName")[0]
if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
} else {
dom.classList.remove("is-invalid");

}
  })
  //输入职位验证
  $("#issuePosition").on('blur', function () {
var dom = $("#issuePosition")[0]
if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
} else {
dom.classList.remove("is-invalid");

}
  })
  //输入邮箱验证
  $("#issueEmail").on('blur', function () {
var dom = $("#issueEmail")[0]
if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
} else {
dom.classList.remove("is-invalid");

}
  })
  //输入电话验证
  $("#issuePhone").on('blur', function () {
var dom = $("#issuePhone")[0]
if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
} else {
dom.classList.remove("is-invalid");

}
  })
  //输入公司名称验证
  $("#issueCorporatename").on('blur', function () {
var dom = $("#issueCorporatename")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入公司电话验证
  $("#issueCorporatephone").on('blur', function () {
var dom = $("#issueCorporatephone")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入信用代码验证
  $("#issueCreditCode").on('blur', function () {
var dom = $("#issueCreditCode")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入国家验证
  $("#issueCountry").on('blur', function () {
var dom = $("#issueCountry")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入省份验证
  $("#issueProvince").on('blur', function () {
var dom = $("#issueProvince")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入城市验证
  $("#issueCity").on('blur', function () {
var dom = $("#issueCity")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入公司地址验证
  $("#issueCompanyaddress").on('blur', function () {
var dom = $("#issueCompanyaddress")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入邮政编码验证
  $("#issuePostalCode").on('blur', function () {
var dom = $("#issuePostalCode")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入注册国家
  $("#issueCountryRegistration").on('blur', function () {
var dom = $("#issueCountryRegistration")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入注册省份
  $("#issueRegisteredProvince").on('blur', function () {
var dom = $("#issueRegisteredProvince")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入注册城市
  $("#issueRegisteredCity").on('blur', function () {
var dom = $("#issueRegisteredCity")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入注册地址
  $("#issueRegisteredAddress").on('blur', function () {
var dom = $("#issueRegisteredAddress")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  //输入注册日期
  $("#issueDateRegistration").on('blur', function () {
var dom = $("#issueDateRegistration")[0]
if(isCompanyInfo == 1){
  if (dom.value == '') {

dom.classList.add("is-invalid"); //添加非法状态
return
  } else {
dom.classList.remove("is-invalid");

  }
}
  })
  
  $('#showDomain').on('click', function (){
console.log(123)
$(this).css("display","none")
$('#hideDomain').css("display","flex")
$('#issueDomainTow').show()
  })
  $('#hideDomain').on('click', function (){
console.log(123)
$(this).css("display","none")
$('#showDomain').css("display","flex")
$('#issueDomainTow').hide()
  })
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>
@include('theme::partials.service-list-scripts', ['sslList' => (bool) ($isSslPage ?? false), 'classifiedList' => true])
@endsection
