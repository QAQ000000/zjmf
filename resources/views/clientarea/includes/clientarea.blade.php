<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

@if($TplName != 'clientarea')
@else
<script>
  $(function () {
var credit = '{!! \think\View::scriptString((($ClientArea['index']['client']['credit'] ?? null) ?? null)) !!}' // 余额
var unpaid = '{!! \think\View::scriptString((($ClientArea['index']['invoice_unpaid'] ?? null) ?? null)) !!}' // 未支付
var creditNum = parseFloat(credit.replace('{!! \think\View::scriptString((($Lang['element'] ?? null) ?? null)) !!}', ''))
var unpaidNum = parseFloat(unpaid.replace('{!! \think\View::scriptString((($Lang['element'] ?? null) ?? null)) !!}', ''))

var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)

if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
  percentage = 0
}
var myChart = echarts.init(document.getElementById("balanceCharts"));
// 资源列表
getSourceList()
  })

  function getSourceList() {
$('#sourceListBox').html(`<div class="h-100 d-flex align-items-center justify-content-center">{!! \think\View::scriptString(\think\View::escapeText((($Lang['data_loading'] ?? null) ?? null))) !!}......</div>`)
$.ajax({
  type: "get",
  url: '{!! \think\View::scriptString((($Setting['web_url'] ?? null) ?? null)) !!}' + '/clientarea',
  data: {
action: 'list'
  },
  success: function (data) {
$('#sourceListBox').html(data)
  }
});
  }
$(function () {
// 状态筛选
var parmas = []
var urlParams = '{!! \think\View::scriptString((implode(',', ($Think['get']['domain_status'] ?? null)) ?? null)) !!}';
var statusSelected = urlParams.split(',')
if(!statusSelected[0]){
  statusSelected=['Pending','Active','Suspended']
}

$('#statusSel').selectpicker('val', statusSelected)
$('#statusSel').on('change', function () {

statusSelected = $('#statusSel').val()
statusSelected.forEach(item => {
parmas += '&domain_status[]=' + item
})

location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}' + parmas
});
// 关键字搜索
$('#searchInp').val('{!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
}
})
$('#searchIcon').on('click', function () {
location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
});

// 排序
$('.bg-light th:not(.checkbox)').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}&keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort=' + (sort ==
'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') +
'&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
})


$(function () {

// 关键字搜索
$('#searchInp2').val('{!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}')

$('#searchInp2').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
}
})
$('#searchIcon2').on('click', function () {
location.href = 'service?groupid={!! \think\View::scriptString((($Think['get']['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
});
})
</script>
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
