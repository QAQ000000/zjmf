<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => 'supporttickets',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if(($SubmitTicket['department'] ?? null))
@if(($Think['get']['step'] ?? null) != '2')
@include('clientarea.supporttickets.supporttickets-one', ['themeAutoInclude' => false, '__includeAttrs' => []])
@else
@include('clientarea.supporttickets.supporttickets-two', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif
@else
@include('clientarea.supporttickets.supporttickets-two', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
