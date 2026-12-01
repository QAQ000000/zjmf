<!-- 锁定提示 模态框 -->
<div class="api-manage-modal">
<div class="api-manage-modal-title">
<p>
<i class="bx bxs-error-circle" style="font-size: 30px;color:#f0ad4e;"></i>
</p>
<p class="ml-10">
{{ $Lang['api_lock_title'] ?? '' }}，<a href="/submitticket">{{ $Lang['api_contact_admin'] ?? '' }}</a>
</p>
</div>
</div>
<script src="@themeAsset('assets/libs/echarts/echarts.min.js')"></script>
@include('theme::partials.page-script', ['qrScript' => 'qruser-api-summary', 'qrScriptConfig' => [
    'locked' => $api_open == 2,
    'activity' => $API['form_api'] ?? null,
]])
