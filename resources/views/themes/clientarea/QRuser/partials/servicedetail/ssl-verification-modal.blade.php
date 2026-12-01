<!-- 验证 -->
  <div class="modal fade" id="sslVerification" tabindex="-1" role="dialog" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document">
  <div class="modal-content">
<div class="modal-header">
  <h5 class="modal-title" id="verificationTitle">域名验证</h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="sslVerificationContent">
  <form>
   <div class="form-group d-j-a-center">
  <label class="col-sm-2 control-label">当前域名</label>
  <div class="col-sm-10">
<div style="display: flex;align-items: center;">
<select style="width: 200px;" class="form-control" id="domainCurrent">
</select>
<div style="margin-left: 20px;">
  <span style="margin-right:10px;">状态：</span>
  <span class="domain-info-status">待验证</span>
</div>
</div>
  </div>
</div>
<div class="form-group d-j-a-center">
  <label for="verificationMethod" class="col-sm-2 control-label">验证方式</label>
  <div class="col-sm-10">
<div class="verification-method">
  <div id="dnsVerification" class="verify_type poitner v-active">dns验证</div>
  <div id="fileVerification" class="verify_type poitner">文件验证</div>
</div>
  </div>
</div>
<div class="form-group d-j-a-center-operation">
  <div class="col-sm-12">
<div id="v-operation-text">1. 创建DNS解析记录</div>
<div style="overflow-x: auto;">
  <div id="dns-table">
<p>选择 DNS 域名授权验证方式，您需要到您的域名解析服务商（如阿里云、新网、腾讯、DNSpod等）提供的系统中进行配置。请根据下列提示，在域名管理处添加一个DNS解析记录，操作完成后，请点击按钮进行检测。</p>
<table class="table table-bordered">
  <tbody>
<tr>
  <td class="td_width" id="record_type">记录类型</td>
  <td id="copyContent"><span id="record_type_info">CNAME</span> <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="record_typecopy" data-clipboard-action="copy" data-clipboard-target="#record_type"></i></td>
</tr>
<tr>
  <td class="td_width" id="host_record">主机记录</td>
  <td id="copyContent"><span id="host_record_info">CNAME</span><i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="host_recordcopy" data-clipboard-action="copy" data-clipboard-target="#host_record"></i></td>
</tr>
<tr>
  <td class="td_width" id="record_value">记录值</td>
  <td id="copyContent"><span id="record_value_info"></span> <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="record_valuecopy" data-clipboard-action="copy" data-clipboard-target="#record_value"></i></td>
</tr>
  </tbody>
</table>
  </div>
  <div id="file-table">
<p>如使用文件验证，请先确保自己网站可以正常访问。（ 注：HTTP 使用80端口，HTTPS 使用443端口），根据提示创建txt验证文件，同时上传到网站根目录  ，并且可以通过浏览器访问。请注意windows无法创建以点（ . ）开头的文件夹需要使用命令行 mkdir .well-known</p>
<table class="table table-bordered">
  <tbody>
<tr>
  <td class="td_width">文件位置</td>
  <td id="copyContent"><span id="file_position"></span><i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="file_positioncopy" data-clipboard-action="copy" data-clipboard-target="#record_value"></i></td>
</tr>
<tr>
  <td class="td_width">文件名称</td>
  <td id="copyContent"><span id="file_name"></span></span> <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="file_namecopy" data-clipboard-action="copy" data-clipboard-target="#record_value"></i></td>
</tr>
<tr>
  <td class="td_width" id="record_value">文件内容</td>
  <td id="copyContent" id="file_verified"><span id="file_verified"></span> <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="file_verifiedcopy" data-clipboard-action="copy" data-clipboard-target="#record_value"></i></td>
</tr>
  </tbody>
</table>
  </div>
</div>
  </div>
</div>
<div class="form-group d-j-a-center">
  <div class="col-sm-12">
<div id="v-operation-text">2.  检查验证状态</div>
<div>
  <span>点击验证按钮检查域名验证状态</span>
  <a href="#">
  <button type="button" style="min-width:80px;" class="btn btn-primary btn-sm waves-effect waves-light" id="inspectVerifyStatus">立即检查</button>
  </a>
</div>
  </div>
</div>
  </form>
</div>
<div class="modal-footer">
  <button  data-dismiss="modal" id="closesslVerification" type="button" style="width:80px;border-color: #6064FF;color:#6064FF;" class="btn btn-outline-light">关闭</button>
</div>
  </div>
</div>
  </div>
