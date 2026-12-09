
//获取验证码
var timer// 设置倒计时
function getCode (getCodeBtn, url, code_captcha) {
  if (!url) return false
  var captchaScope = getCodeBtn.closest?.("form") || document
  var formdata
  if ($(getCodeBtn).data("disabled")) return false
  if (url == "register_email_send") {
    if (!$('#emailInp').val().trim()) {
      return toastr.error('邮箱不能为空')
    }
    formdata = { mk: mk, email: $('#emailInp').val(), captcha: $('#captcha_allow_register_email_captcha').val() }
  } else if (url == "register_phone_send") {
    if (!$('#phoneInp').val().trim()) {
      return toastr.error('手机号不能为空')
    }
    formdata = { mk: mk, phone: $('#phoneInp').val(), phone_code: $('#phoneCodeSel').val(), captcha: $('#captcha_allow_register_phone_captcha').val() }
  } else if (url == "login_send") {
    if (!$('#phoneInp').val().trim()) {
      return toastr.error('手机号不能为空')
    }
    formdata = { mk: mk, phone: $('#phoneInp').val(), phone_code: $('#phoneCodeSel').val(), captcha: $('#captcha_allow_login_code_captcha').val() }
  } else if (url == "login/second_verify_send") {
    var secondVerifyType = $("#secondVerifyType").val()
    var loginType = $("#secondVerifyModal").data("loginType")
    var loginForm = $("#" + loginType + " form:not(#emailCodeForm)")
    if (!loginForm.length) return false
    formdata = { action: "login", "username": loginForm.find("input[name='" + loginType + "']").val(), "password": loginForm.find("input[name='password']").val(), type: secondVerifyType }
  } else if (url == "reset_phone_send") {
    formdata = { mk: mk, phone: $('#phoneInp').val(), phone_code: $('#phoneCodeSel').val(), captcha: $('#captcha_allow_phone_forgetpwd_captcha').val() }
  } else if (url == "reset_email_send") {
    formdata = { mk: mk, email: $('#emailInp').val(), captcha: $('#captcha_allow_email_forgetpwd_captcha').val() }
  } else if (url == "oauth/bind_phone_send") {
    formdata = { mk: mk, phone: $('#phoneInp').val(), phone_code: $('#phoneCodeSel').val(), captcha: $('#captcha_allow_register_phone_captcha').val() }
  } else if (url == "oauth/bind_email_send") {
    formdata = { mk: mk, email: $('#emailInp').val(), captcha: $('#captcha_allow_register_email_captcha').val() }
  }
  if (code_captcha) Object.assign(formdata, window.ZjmfCaptcha?.values(code_captcha, captchaScope))
  $(getCodeBtn).data("disabled", true)
  $.ajax({
    type: "POST",
    url: url,
    data: formdata,
    dataType: "json",
    success: function (res) {
      if (res.status !== 200) {
        $(getCodeBtn).text('获取验证码')
        clearInterval(timer)
        toastr.error(res.msg, undefined, {escapeHtml: true})
        if (code_captcha) window.ZjmfCaptcha?.after(code_captcha, captchaScope, res)
        $(getCodeBtn).removeData("disabled")
      } else {
        setCutdown(getCodeBtn)
        toastr.success(res.msg, undefined, {escapeHtml: true})
        if (code_captcha) window.ZjmfCaptcha?.after(code_captcha, captchaScope, res)
      }

    },
    error: function (e) {
      clearInterval(timer)
      $(getCodeBtn).text('获取验证码').removeAttr('disabled').removeData("disabled")
      toastr.error(e.responseJSON && e.responseJSON.msg || '验证码发送失败，请重试')
      if (code_captcha) window.ZjmfCaptcha?.after(code_captcha, captchaScope, e.responseJSON)
    }
  })
}
function setCutdown (getCodeBtn) {
  clearInterval(timer)
  var seconds = 60
  timer = setInterval(function () {
    if (seconds == 0) {
      $(getCodeBtn).text('获取验证码')
      $(getCodeBtn).removeAttr('disabled')
      $(getCodeBtn).removeData("disabled")
      clearInterval(timer)
      return
    }
    seconds--
    $(getCodeBtn).text(seconds + 's后重试')
    $(getCodeBtn).attr('disabled', 'disabled')
    $(getCodeBtn).data("disabled", true)
  }, 1000)
}
//二次验证模态框
function loginBefore (loginType) {
  var loginForm = $("#" + loginType + " form:not(#emailCodeForm)")
  var purpose = "allow_login_" + loginType + "_captcha"
  $.get("login/second_verify_page", { "username": loginForm.find("input[name='" + loginType + "']").val(), "password": loginForm.find("input[name='password']").val() }, function (res) {
    if (res.status == 200) {
      $('#secondVerifyModal').data("loginType", loginType).modal('show')
      var select = $("#secondVerifyModal select").empty()
      $.each(res.data.allow_type, function (i, v) {
        select.append($('<option>').val(v.name).text(v.name_zh + ':' + v.account))
      })
    } else {
      toastr.error(res.msg, undefined, {escapeHtml: true})
      window.ZjmfCaptcha?.after(purpose, loginForm[0], res)
    }
  }, 'json')
}
//二次验证提交数据
$(function () {
  $('#secondVerifySubmit').on('click', function () {
    var loginType = $("#secondVerifyModal").data("loginType")
    var loginForm = $("#" + loginType + " form:not(#emailCodeForm)")
    if (!loginForm.length) return false
    $.each({ code: $("#secondVerifyCode").val(), code_type: $("#secondVerifyType").val() }, function (name, value) {
      var input = loginForm.find('input[name="' + name + '"]')
      if (!input.length) input = $('<input>', { type: 'hidden', name: name }).appendTo(loginForm)
      input.val(value).prop('disabled', false)
    })
    loginForm.submit()
  })
})
//收验证码和密码切换

function phoneCheck (button, phone) {
  if (button) $(button).hide().siblings().show()
  if (phone == "allow_login_phone_captcha") {
    $("#phone form").attr("action", "/login?action=phone_code")
    $(".allow_login_phone_captcha").hide()
    $(".allow_login_phone_captcha input").attr("disabled", "disabled")
    $(".allow_login_code_captcha").show()
    $(".allow_login_code_captcha input").removeAttr("disabled")
  } else if (phone == "allow_login_code_captcha") {
    $("#phone form").attr("action", "/login?action=phone")
    $(".allow_login_code_captcha").hide()
    $(".allow_login_code_captcha input").attr("disabled", "disabled")
    $(".allow_login_phone_captcha").show()
    $(".allow_login_phone_captcha input").removeAttr("disabled")
  }
}

//获取验证码
function getVerify (type, id) {
  return window.ZjmfCaptcha?.refresh(type, id)
}

function encrypt (str) {
  const key = CryptoJS.enc.Utf8.parse("BibrIyAiQ8kd1EsK")
  const iv = CryptoJS.enc.Utf8.parse("cd4b8b5f1c4305f1")
  var encrypted = CryptoJS.AES.encrypt(str, key, {
    mode: CryptoJS.mode.CBC,
    padding: CryptoJS.pad.Pkcs7,
    iv: iv,
  }).toString()
  return encrypted
}

function encryptPass (id) {
  let pwd = document.getElementById(id)
  pwd.value = encrypt(pwd.value)
  var form = pwd.form
  var version = form.querySelector('input[name="password_transport"]')
  if (!version) {
    version = document.createElement('input')
    version.type = 'hidden'
    version.name = 'password_transport'
    form.appendChild(version)
  }
  version.value = 'aes-cbc-2026'
  return true
}
