$('.accountLogin,#hwAccountLinkDiv').click(function(){
	$('#QRLoginDiv,#email').addClass('ng-hide');
	$('#phone,#iamCheckArea').removeClass('ng-hide');
	$('.accountLogin div').addClass('selectedType');
	$('.QRLogin div').removeClass('selectedType');
});
$('#IAMLinkDiv,#IAMLinkDi').click(function(){
	$('#phone,#iamCheckArea').addClass('ng-hide');
	$('#email').removeClass('ng-hide');
	$('.QRLogin div').addClass('selectedType');
	$('.accountLogin div').removeClass('selectedType');
});
$('#languageSwitch').click(function(_0x263605){
	_0x263605.stopPropagation();
	$('#loginPageLanguages').slideToggle();
});
$(document).click(function(){
	$('#loginPageLanguages').hide();
});
$('.pwdShowimg').click(function(){
	if($('#phonePwdInp').attr('type')=='password'){
		$('#phonePwdInp').attr('type','text');
		$('.pwdShowimg').addClass('iam-icon-action-state-visible');
		$('.pwdShowimg').removeClass('iam-icon-action-state-invisible');
	}else{
		$('#phonePwdInp').attr('type','password');
		$('.pwdShowimg').removeClass('iam-icon-action-state-visible');
		$('.pwdShowimg').addClass('iam-icon-action-state-invisible');
	}
});

// 全局回车键登录功能
$(document).keydown(function(e) {
	if (e.keyCode === 13 && !$(e.target).closest("#emailCodeForm, #alternativeSecondForm, [data-email-mode], [data-passkey-login]").length) { // 回车键
		e.preventDefault();
		
		// 检查当前激活的登录表单
		if ($('#email').hasClass('active') || !$('#email').hasClass('ng-hide')) {
			// 邮箱/ID登录表单激活
			var emailForm = $('#email form:visible');
			if (emailForm.length > 0) {
				var loginBtn = emailForm.find('button[type="submit"], button[onclick*="loginBefore"]');
				if (loginBtn.length > 0 && loginBtn.is(':visible')) {
					loginBtn.click();
				}
			}
		} else if ($('#phone').length > 0 && !$('#phone').hasClass('ng-hide')) {
			// 手机登录表单激活
			var phoneForm = $('#phone form');
			if (phoneForm.length > 0) {
				var loginBtn = phoneForm.find('button[type="submit"], button[onclick*="loginBefore"]').filter(':visible');
				if (loginBtn.length > 0) {
					loginBtn.click();
				}
			}
		}
	}
});