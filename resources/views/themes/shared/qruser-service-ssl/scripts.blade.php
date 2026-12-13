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
