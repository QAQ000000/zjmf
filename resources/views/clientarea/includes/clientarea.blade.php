
@if($TplName != 'clientarea')
@else()
<script>
  $(function () {
var credit = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ClientArea['index']['client']['credit'] ?? null) ?? null)) !!}' // 余额
var unpaid = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ClientArea['index']['invoice_unpaid'] ?? null) ?? null)) !!}' // 未支付
var creditNum = parseFloat(credit.replace('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['element'] ?? null) ?? null)) !!}', ''))
var unpaidNum = parseFloat(unpaid.replace('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['element'] ?? null) ?? null)) !!}', ''))

var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)

if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
  percentage = 0
}
var myChart = echarts.init(document.getElementById("balanceCharts"));
// 资源列表
getSourceList()
  })

  function getSourceList() {
$('#sourceListBox').html(`<div class="h-100 d-flex align-items-center justify-content-center">{!! \App\Services\Theme\ThemeOutput::jsFragment(e((($Lang['data_loading'] ?? null) ?? null))) !!}......</div>`)
$.ajax({
  type: "get",
  url: '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Setting['web_url'] ?? null) ?? null)) !!}' + '/clientarea',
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
var urlParams = '{!! \App\Services\Theme\ThemeOutput::jsFragment((implode(',', ($themeQuery['domain_status'] ?? null)) ?? null)) !!}';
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

location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}' + parmas
});
// 关键字搜索
$('#searchInp').val('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
}
})
$('#searchIcon').on('click', function () {
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
});

// 排序
$('.bg-light th:not(.checkbox)').on('click', function () {
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}&keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort=' + (sort ==
'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') +
'&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
})


$(function () {

// 关键字搜索
$('#searchInp2').val('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}')

$('#searchInp2').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
}
})
$('#searchIcon2').on('click', function () {
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['groupid'] ?? null) ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
});
})
</script>
@endif()