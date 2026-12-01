@use('App\Services\Theme\ThemeOutput', 'Theme')

@if($TplName != 'clientarea')
@else
<script>
  $(function () {
var credit = '{!! Theme::jsFragment(($ClientArea['index']['client']['credit'] ?? null)) !!}' // 余额
var unpaid = '{!! Theme::jsFragment(($ClientArea['index']['invoice_unpaid'] ?? null)) !!}' // 未支付
var creditNum = parseFloat(credit.replace('{!! Theme::jsFragment(($Lang['element'] ?? null)) !!}', ''))
var unpaidNum = parseFloat(unpaid.replace('{!! Theme::jsFragment(($Lang['element'] ?? null)) !!}', ''))

var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)

if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
  percentage = 0
}
var myChart = echarts.init(document.getElementById("balanceCharts"));
// 资源列表
getSourceList()
  })

  function getSourceList() {
$('#sourceListBox').html(`<div class="h-100 d-flex align-items-center justify-content-center">{!! Theme::jsFragment(e(($Lang['data_loading'] ?? null))) !!}......</div>`)
$.ajax({
  type: "get",
  url: '{!! Theme::jsFragment(($Setting['web_url'] ?? null)) !!}' + '/clientarea',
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
var urlParams = '{!! Theme::jsFragment((implode(',', ($themeQuery['domain_status'] ?? null)) ?? null)) !!}';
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

location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}' + parmas
});
// 关键字搜索
$('#searchInp').val('{!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
}
})
$('#searchIcon').on('click', function () {
location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}&keywords=' + $('#searchInp').val() +
'&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
});

// 排序
$('.bg-light th:not(.checkbox)').on('click', function () {
var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}&keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort=' + (sort ==
'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') +
'&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
})
})


$(function () {

// 关键字搜索
$('#searchInp2').val('{!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}')

$('#searchInp2').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
}
})
$('#searchIcon2').on('click', function () {
location.href = 'service?groupid={!! Theme::jsFragment(($themeQuery['groupid'] ?? null)) !!}&keywords=' + $('#searchInp2').val() +
'&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
});
})
</script>
@endif