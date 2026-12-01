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
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['used_domainNames'] ?? null) ?? '' ?? null) }}" class="form-control" id="IssueDomain" name="used_domainNames" placeholder="请输入签发域名">
  </div>
</div>
<div class="form-group d-j-a-center" id="issueDomainTow" style="">
  <label for="IssueDomainTow" class="col-sm-3 control-label label-text-right"></label>
  <div class="col-sm-9">
<textarea class="form-control" rows="5" name="domainNames" id="domainVerification" placeholder="不同域名或公网 IP 地址之间请使用换行符隔开，我们支持以下格式：
idcsmart.com
*.idcsmart.com">{{ (($Detail['host_data']['certssl_orderinfo']['domainNames'] ?? null) ?? '' ?? null) }}</textarea>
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
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['lastname'] ?? null) ?? '' ?? null) }}" class="form-control" name="lastname" id="issueLastname" placeholder="请输入姓">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueName" class="col-sm-3 control-label label-text-right">名</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['firstname'] ?? null) ?? '' ?? null) }}" class="form-control" name="firstname" id="issueName" placeholder="请输入名">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePosition" class="col-sm-3 control-label label-text-right">职位</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['position'] ?? null) ?? '' ?? null) }}" class="form-control" name="position" id="issuePosition" placeholder="请输入职位">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueEmail" class="col-sm-3 control-label label-text-right">邮箱</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['email'] ?? null) ?? '' ?? null) }}" class="form-control" name="email" id="issueEmail" placeholder="请输入邮箱">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePhone" class="col-sm-3 control-label label-text-right">电话</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['telephone'] ?? null) ?? '' ?? null) }}" class="form-control" name="telephone" id="issuePhone" placeholder="请输入电话">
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
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['orgName'] ?? null) ?? '' ?? null) }}" class="form-control" name="orgName" id="issueCorporatename" placeholder="请输入公司名称">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCorporatephone" class="col-sm-3 redStar control-label label-text-right">公司电话</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['company_phone'] ?? null) ?? '' ?? null) }}" class="form-control" id="issueCorporatephone" name="company_phone" placeholder="请输入公司名称">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCreditCode" class="col-sm-3 redStar control-label label-text-right">信用代码</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['creditCode'] ?? null) ?? '' ?? null) }}" class="form-control" name="creditCode" id="issueCreditCode" placeholder="请输入信用代码">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCountry" class="col-sm-3 redStar control-label label-text-right">国家</label>
  <div class="col-sm-9">
<select class="form-control" id="issueCountry" name="country">
  @foreach(($Detail['host_data']['iso_arr'] ?? []) as $key => $val)
  <option value="{{ $val['iso'] ?? '' }}" {{ ((isset($Detail['host_data']['certssl_orderinfo']['country']) && ($Detail['host_data']['certssl_orderinfo']['country'] ?? null) == ($val['iso'] ?? null))) ? (' selected ') : '' }}  {{ ((!isset($Detail['host_data']['certssl_orderinfo']['country']) && ($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  {{ ((isset($Detail['host_data']['certssl_orderinfo']['country']) && empty($Detail['host_data']['certssl_orderinfo']['country']) && ($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  >{{ $val['name_zh'] ?? '' }}({{ $val['iso'] ?? '' }})</option>
  @endforeach
</select>
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueProvince" class="col-sm-3 redStar control-label label-text-right">省份</label>
  <div class="col-sm-9">
  <input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['province'] ?? null) ?? '' ?? null) }}" class="form-control" name="province" id="issueCreditCode" placeholder="请输入省份">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCity" class="col-sm-3 redStar control-label label-text-right">城市</label>
  <div class="col-sm-9">
  <input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['locality'] ?? null) ?? '' ?? null) }}" class="form-control" name="locality" id="issueCreditCode" placeholder="请输入城市">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCompanyaddress" class="col-sm-3 redStar control-label label-text-right">公司地址</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['address'] ?? null) ?? '' ?? null) }}" class="form-control" id="issueCompanyaddress" name="address" placeholder="请输入公司地址">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issuePostalCode" class="col-sm-3 redStar control-label label-text-right">邮政编码</label>
  <div class="col-sm-9">
  <input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['postalCode'] ?? null) ?? '' ?? null) }}" class="form-control" id="issuePostalCode" placeholder="请输入邮政编码" name="postalCode">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueCountryRegistration" class="col-sm-3 redStar control-label label-text-right">注册国家</label>
  <div class="col-sm-9">
  <select class="form-control" id="issueCountry" name="joiCountry">
  @foreach(($Detail['host_data']['iso_arr'] ?? []) as $key => $val)
  <option value="{{ $val['iso'] ?? '' }}" {{ ((isset($Detail['host_data']['certssl_orderinfo']['joiCountry']) && ($Detail['host_data']['certssl_orderinfo']['joiCountry'] ?? null) == ($val['iso'] ?? null))) ? (' selected ') : '' }}  {{ ((!isset($Detail['host_data']['certssl_orderinfo']['joiCountry']) && ($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  {{ ((isset($Detail['host_data']['certssl_orderinfo']['joiCountry']) && empty($Detail['host_data']['certssl_orderinfo']['joiCountry']) && ($val['iso'] ?? null) == 'CN')) ? (' selected ') : '' }}  >{{ $val['name_zh'] ?? '' }}({{ $val['iso'] ?? '' }})</option>
  @endforeach
  </select>
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredProvince" class="col-sm-3 redStar control-label label-text-right">注册省份</label>
  <div class="col-sm-9">
  <input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['joiProvince'] ?? null) ?? '' ?? null) }}" class="form-control" name="joiProvince" id="issueCreditCode" placeholder="请输入注册省份">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredCity" class="col-sm-3 redStar control-label label-text-right">注册城市</label>
  <div class="col-sm-9">
  <input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['joiLocality'] ?? null) ?? '' ?? null) }}" class="form-control" name="joiLocality" id="issueCreditCode" placeholder="请输入注册城市">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueRegisteredAddress" class="col-sm-3 redStar control-label label-text-right">注册地址</label>
  <div class="col-sm-9">
<input type="text" value="{{ (($Detail['host_data']['certssl_orderinfo']['registryAddr'] ?? null) ?? '' ?? null) }}" class="form-control" id="issueRegisteredAddress" placeholder="请输入注册地址" name="registryAddr">
  </div>
</div>
<div class="form-group d-j-a-center col-sm-12 col-md-6">
  <label for="issueDateRegistration" class="col-sm-3 redStar control-label label-text-right">注册日期</label>
  <div class="col-sm-9">
<input type="date" value="{{ (($Detail['host_data']['certssl_orderinfo']['dateOfIncorporation'] ?? null) ?? '' ?? null) }}" class="form-control" id="issueDateRegistration" placeholder="请输入注册日期" name="dateOfIncorporation">
  </div>
</div>
  </div>
</div>
  </div>
<input type="hidden" name="id" value="{{ $Detail['host_data']['id'] ?? '' }}">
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
