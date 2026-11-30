<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'height' => '250',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.summernote', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'height' => '250',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.markdown', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
<style>
   .was-validated .custom-control-input:valid ~ .custom-control-label::before{
background-color: #fff;
  }
  .bootstrap-select.is-valid .dropdown-toggle, .was-validated .bootstrap-select select:valid+.dropdown-toggle{
  border: 1px solid #ced4da;
  }
.biankuang{
border: 1px solid #ced4da;
  }
  .form-control.is-valid, .was-validated .form-control:valid{
display: block;
width: 100%;
padding: 0.47rem 0.75rem;
font-size: 0.8125rem;
font-weight: 400;
line-height: 1.5;
color: #495057; 
background-color: #fff;
background-clip: padding-box;
border: 1px solid #ced4da;
border-radius: 0.25rem;
background-image: url(data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0idXRmLTgiP…45NSwyLjI2LDYsMi4xMyw2LDJWMS41QzYsMS4yMiw1Ljc4LDEsNS41LDF6Ii8+Cjwvc3ZnPgo=);
background-position-y: 50%;
background-position-x: calc(100% - 11px);
background-repeat: no-repeat;
padding-right: 24px;
  }
</style>
<div class="card">
<div class="card-body">

<form method="post" class="needs-validation" novalidate enctype="multipart/form-data">
<div class="row">
<div class="col-sm-4 col-12">
<div class="form-group">
<label class="form-control-label" for="dptid">{{ \App\Services\Theme\BladeRenderer::text((($Lang['department'] ?? null) ?? null)) }}</label>
<select class="form-control selectpicker" data-style="btn-default" id="dptid" name="dptid" onchange="window.location.href='submitticket?step=2&dptid='+$(this).val()">
@foreach((($SubmitTicket['department'] ?? null) ?? []) as $department)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($department['id'] ?? null) ?? null)) }}" @if(($Think['get']['dptid'] ?? null)==($department['id'] ?? null))selected<?php ?>@endif> {{ \App\Services\Theme\BladeRenderer::text((($department['name'] ?? null) ?? null)) }}</option> @endforeach </select> </div> </div> <div class="col-sm-4 col-12">
<div class="form-group">
<label class="form-control-label" for="hostid">{{ \App\Services\Theme\BladeRenderer::text((($Lang['related_products'] ?? null) ?? null)) }}</label>
<select class="form-control selectpicker" data-style="btn-default" id="hostid" name="hostid">
@foreach((($SubmitTicket['ticketpage']['host_list'] ?? null) ?? []) as $key => $host)
<option value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" @if(($Think['get']['pid'] ?? null)==$key)selected<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text(($host ?? null)) }} </option> @endforeach </select>
</div> </div> <div class="col-sm-4 col-12">
<div class="form-group">
<label class="form-control-label" for="priority">{{ \App\Services\Theme\BladeRenderer::text((($Lang['priority'] ?? null) ?? null)) }}</label>
<select class="form-control selectpicker" data-style="btn-default" id="priority" name="priority">
@foreach((($SubmitTicket['ticketpage']['priority'] ?? null) ?? []) as $key => $priority)
<option value="{{ \App\Services\Theme\BladeRenderer::text(strtolower((string)($key ?? null))) }}" @if($key=='Medium')selected<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text(($priority ?? null)) }} </option>
@endforeach </select> </div> </div> <div class="col-12">
<div class="form-group">
<label class="form-control-label" for="title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['title'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" id="title" name="title" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['title'] ?? null) ?? null)) }}" required/>
</div>
</div>
<div class="col-12">
@foreach(($ticketCustom ?? []) as $k => $list)
<div class="form-group">
<label for="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}</label>
@if(($list['fieldtype'] ?? null) == 'dropdown')
<!-- 下拉 -->
<select name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" data-style="btn-default" class="form-control selectpicker" {{ \App\Services\Theme\BladeRenderer::text((($list['required'] ?? null) ? 'required' : '' ?? null)) }}>
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
<option value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" @if((isset($_fields[$key]))) selected @endif>{{ \App\Services\Theme\BladeRenderer::text(($val ?? null)) }}</option>
@endforeach
</select>
@elseif(($list['fieldtype'] ?? null) == 'password')
<!-- 密码 -->
<input name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="password" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif<?php ?>class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['custom_password_box'] ?? null) ?? null)) }}" {{ \App\Services\Theme\BladeRenderer::text((($list['required'] ?? null) ? 'required' : '' ?? null)) }}/>
@elseif(($list['fieldtype'] ?? null) == 'text' || ($list['fieldtype'] ?? null) == 'link')
<!-- 文本框、链接 -->
<input name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="text" class="form-control" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" {{ \App\Services\Theme\BladeRenderer::text((($list['required'] ?? null) ? 'required' : '' ?? null)) }}/>
@elseif(($list['fieldtype'] ?? null) == 'tickbox')

<!-- 选项框 -->
   <div class="custom-control custom-switch mb-3" dir="ltr">
<input type="checkbox" class="custom-control-input" name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif id="customSwitchsizesm" {{ \App\Services\Theme\BladeRenderer::text((($list['required'] ?? null) ? 'required' : '' ?? null)) }}>
<label class="custom-control-label" for="customSwitchsizesm"></label>
</div>
<!-- <input type="checkbox" class="custom-control-input" name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif>{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }} -->
@elseif(($list['fieldtype'] ?? null) == 'textarea')
<!-- 文本域 -->
<textarea name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" cols="30" rows="10" class="form-control" {{ \App\Services\Theme\BladeRenderer::text((($list['required'] ?? null) ? 'required' : '' ?? null)) }}>@if((isset($_fields[($list['id'] ?? null)]))) {{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }} @endif</textarea>
@endif
</div>
@endforeach
</div>
<div class="col-12">
<div class="form-group">
<label class="form-control-label" for="content">{{ \App\Services\Theme\BladeRenderer::text((($Lang['content'] ?? null) ?? null)) }}</label>
<textarea class="form-control" id="content" name="content" rows="10"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_question'] ?? null) ?? null)) }}" required></textarea>
<!-- <textarea class="form-control markdown" id="content" name="content" rows="10"
placeholder="请输入问题" required data-provide="markdown-editable"></textarea> -->
<!-- <div class="markdown"></div> -->
</div>
</div>
<div class="col-12">
<div class="form-group">
<label class="form-control-label col-form-label col-12">{{ \App\Services\Theme\BladeRenderer::text((($Lang['attachment'] ?? null) ?? null)) }}</label>
<div class="row" id="filelist">
<div class="col-12 mb-2 filebox d-flex justify-content-between">
<input type="file" class="form-control-file fileWacth w-75"  name="attachments[]">
<a class="btn btn-danger deletefileBtn" style="display:none">{{ \App\Services\Theme\BladeRenderer::text((($Lang['delete'] ?? null) ?? null)) }}</a>
</div>
</div>
<a class="btn btn-success mt-2" id="addFileBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_more'] ?? null) ?? null)) }}</a>
</div>
</div>
<div class="col-6 col-sm-3">
<div class="form-group">
<button type="submit" class="btn btn-primary btn-block submitBtn">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['submit_work_order'] ?? null) ?? null)) }}</span>
</button>
</div>
</div>
<div class="col-6 col-sm-3">
<div class="form-group">
<a href="supporttickets" class="btn btn-block btn-light @if($Night)bg-white<?php ?>@else<?php ?>@endif">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</a>
</div>
</div>
</div>

</form>
</div>
</div>
<script>
  // Example starter JavaScript for disabling form submissions if there are invalid fields
  (function() {
'use strict';
window.addEventListener('load', function() {
  // Fetch all the forms we want to apply custom Bootstrap validation styles to
  var forms = document.getElementsByClassName('needs-validation');
  // Loop over them and prevent submission
  console.log(forms);
  var validation = Array.prototype.filter.call(forms, function(form) {

form.addEventListener('submit', function(event) {
  if (form.checkValidity() === false) {
event.preventDefault();
event.stopPropagation();
  }else{
// 提交按钮加载中
// $("form").submit();
$('.submitBtn').empty()
$('.submitBtn').prepend(`<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>提交工单`);
  $('.submitBtn').attr('disabled', true);
  }
  
  form.classList.add('was-validated');
}, false);
  });
},false);
  })();
  
  </script>
<script>
$(function () {
// 添加更多附件
$('#addFileBtn').on('click', function () {
var fileHtml = `
<div class="col-12 mb-2 filebox d-flex justify-content-between">
<input type="file" class="form-control-file fileWacth w-75" name="attachments[]">
<a class="btn btn-danger deletefileBtn" style="display:none">删除</a>
</div>
`
$('#filelist').append(fileHtml)
});

// 删除附件
$('#filelist').on('click', '.deletefileBtn', function () {
$(this).hide().parent('.filebox').remove()
});
$('#filelist').on('change','.fileWacth',function(){
  if($(this).prop('files').length){
$(this).next().show()
  }
})

})
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
