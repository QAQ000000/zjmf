$('#phoneInp,#phonePwdInp,#phoneCodeInp').keyup(function(){
	if(($('#phoneInp').val().length>0)&&($('#phonePwdInp').val().length>0)||($('#phoneInp').val().length>0)&&($('#phoneCodeInp').val().length>0)){
		$('#button .zdbtn').removeClass('loginBtnDisabled ng-hide');
		$('#button .zdbt').addClass('ng-hide');
		return false;
	}else{
		$('#button .zdbtn').addClass('loginBtnDisabled ng-hide');
		$('#button .zdbt').removeClass('ng-hide');
		return false;
	}
});
$('#emailInp,#emailPwdInp').keyup(function(){
	if(($('#emailInp').val().length>0)&&($('#emailPwdInp').val().length>0)){
		$('#buttonArea .zdbtn').removeClass('loginBtnDisabled ng-hide');
		$('#buttonArea .zdbt').addClass('ng-hide');
		return false;
	}else{
		$('#buttonArea .zdbtn').addClass('loginBtnDisabled ng-hide');
		$('#buttonArea .zdbt').removeClass('ng-hide');
		return false;
	}
});