@php($upstreamHostId = \App\Services\Logic\ClientHostDetails::positiveId($themeQuery['id'] ?? null))
@if(($Detail['upstream_info_available'] ?? false) && $upstreamHostId > 0)
<div class="mt-3" id="upstream-info-widget-{{ $upstreamHostId }}">
  <button type="button" class="btn btn-outline-primary js-pull-upstream-info"
    data-host-id="{{ $upstreamHostId }}" aria-controls="upstream-info-result-{{ $upstreamHostId }}">
    拉取上游信息
  </button>
  <div id="upstream-info-result-{{ $upstreamHostId }}" class="mt-2 small" role="status" aria-live="polite" hidden>
    <dl class="row mb-0">
      <dt class="col-sm-3">上游状态</dt><dd class="col-sm-9" data-upstream-field="domainstatus_desc"></dd>
      <dt class="col-sm-3">域名/主机名</dt><dd class="col-sm-9" data-upstream-field="domain"></dd>
      <dt class="col-sm-3">到期时间</dt><dd class="col-sm-9" data-upstream-field="nextduedate"></dd>
      <dt class="col-sm-3">主 IP</dt><dd class="col-sm-9" data-upstream-field="dedicatedip"></dd>
      <dt class="col-sm-3">附加 IP</dt><dd class="col-sm-9" data-upstream-field="assignedips"></dd>
      <dt class="col-sm-3">用户名</dt><dd class="col-sm-9" data-upstream-field="username"></dd>
      <dt class="col-sm-3">操作系统</dt><dd class="col-sm-9" data-upstream-field="os"></dd>
      <dt class="col-sm-3">端口</dt><dd class="col-sm-9" data-upstream-field="port"></dd>
      <dt class="col-sm-3">流量用量/上限</dt><dd class="col-sm-9" data-upstream-field="bandwidth"></dd>
      <dt class="col-sm-3">拉取时间</dt><dd class="col-sm-9" data-upstream-field="pulled_at"></dd>
    </dl>
  </div>
</div>
@once
<script>
(function ($) {
  'use strict';
  $(document).on('click', '.js-pull-upstream-info', function () {
    var button = $(this);
    var hostId = String(button.attr('data-host-id') || '');
    var result;
    if (!/^[1-9][0-9]*$/.test(hostId) || button.data('busy')) return;
    hostId = parseInt(hostId, 10);
    result = $('#upstream-info-result-' + hostId);
    button.data('busy', true).prop('disabled', true).text('正在拉取…');
    $.ajax({
      type: 'POST',
      url: setting_web_url + '/provision/upstream-info',
      dataType: 'json',
      data: {id: hostId}
    }).done(function (response) {
      if (!response || response.status !== 200 || !response.data) {
        result.prop('hidden', true);
        if (window.toastr) window.toastr.error((response && response.msg) || '拉取上游信息失败');
        return;
      }
      var data = response.data;
      result.find('[data-upstream-field="domainstatus_desc"]').text(data.domainstatus_desc || data.domainstatus || '未知');
      result.find('[data-upstream-field="domain"]').text(data.domain || '-');
      result.find('[data-upstream-field="nextduedate"]').text(data.nextduedate || '-');
      result.find('[data-upstream-field="dedicatedip"]').text(data.dedicatedip || '-');
      result.find('[data-upstream-field="assignedips"]').text((data.assignedips || []).join(', ') || '-');
      result.find('[data-upstream-field="username"]').text(data.username || '-');
      result.find('[data-upstream-field="os"]').text(data.os || '-');
      result.find('[data-upstream-field="port"]').text(data.port == null ? '-' : String(data.port));
      var usage = data.bwusage == null ? '-' : String(data.bwusage);
      var limit = data.bwlimit == null ? '-' : String(data.bwlimit);
      result.find('[data-upstream-field="bandwidth"]').text(usage + ' / ' + limit);
      result.find('[data-upstream-field="pulled_at"]').text(data.pulled_at || '-');
      result.prop('hidden', false);
      if (window.toastr) window.toastr.success(response.msg || '上游信息已更新');
    }).fail(function (xhr) {
      result.prop('hidden', true);
      var response = xhr.responseJSON || {};
      if (window.toastr) window.toastr.error(response.msg || '拉取上游信息失败，请稍后重试');
    }).always(function () {
      button.data('busy', false).prop('disabled', false).text('拉取上游信息');
    });
  });
}(jQuery));
</script>
@endonce
@endif
