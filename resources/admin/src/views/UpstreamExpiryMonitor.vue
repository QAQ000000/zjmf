<template>
  <section aria-labelledby="expiry-monitor-title" style="min-width: 0">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px">
      <h2 id="expiry-monitor-title">到期差异监控</h2>
      <el-button type="primary" size="small" :loading="running" @click="run">立即检测</el-button>
    </div>
    <el-card shadow="never" style="margin: 12px 0">
      <div style="display: flex; flex-wrap: wrap; gap: 12px 24px" aria-live="polite">
        <span>最近巡检 {{ date(lastRun.last_run_at) }}</span>
        <span>扫描 {{ lastRun.checked == null ? '—' : lastRun.checked }}</span>
        <span>差异 {{ lastRun.mismatch == null ? '—' : lastRun.mismatch }}</span>
        <span>错误 {{ lastRun.error == null ? '—' : lastRun.error }}</span>
        <span v-if="lastRun.skipped">延期检测 {{ lastRun.skipped }}</span>
      </div>
    </el-card>

    <el-card v-loading="loadingConfig" shadow="never" style="margin-bottom: 16px">
      <h3 slot="header">监控与告警规则</h3>
      <el-alert v-if="configError" :title="configError" type="error" :closable="false" />
      <el-form v-if="rules" :model="rules" label-position="top" size="small" @submit.native.prevent="save">
        <el-row :gutter="16">
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="自动巡检">
              <el-switch v-model="rules.enabled" :active-value="1" :inactive-value="0" />
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="巡检频率">
              <el-radio-group v-model="rules.frequency">
                <el-radio label="hourly">每小时</el-radio>
                <el-radio label="daily">每天</el-radio>
              </el-radio-group>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="对比方向">
              <el-select v-model="rules.direction" style="width: 100%">
                <el-option label="双向差异" value="both" />
                <el-option label="仅上游更早到期" value="upstream_earlier" />
                <el-option label="仅本地更早到期" value="local_earlier" />
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="差异天数阈值">
              <el-input-number v-model="rules.diff_days" :min="0" :precision="0" />
              <div>本地与上游到期时间的绝对差须大于阈值 × 24 小时。</div>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="单次异常提醒次数上限">
              <el-input-number v-model="rules.max_alerts" :min="0" :max="4294967295" :precision="0" />
              <div>0 表示不限。达到上限后停止重复提醒，恢复或到期时间变化后重新计数。</div>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="纳入检测的产品状态">
              <el-select v-model="rules.host_statuses" multiple collapse-tags style="width: 100%">
                <el-option v-for="item in hostStatuses" :key="item.value" :value="item.value" :label="item.label" />
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="接收管理员">
              <el-select v-model="rules.admin_ids" multiple collapse-tags filterable style="width: 100%">
                <el-option v-for="admin in admins" :key="admin.id" :value="Number(admin.id)" :label="adminName(admin)">
                  <span>{{ adminName(admin) }}</span>
                  <el-tag v-for="(label, channel) in channels" v-show="admin.notification_channels[channel]"
                    :key="channel" size="mini">{{ label }}</el-tag>
                </el-option>
              </el-select>
              <div>未配置对应联系方式的管理员会跳过该渠道。</div>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :sm="12" :lg="8">
            <el-form-item label="发送渠道">
              <el-checkbox-group v-model="rules.channels">
                <el-checkbox v-for="(label, channel) in channels" :key="channel" :label="channel">{{ label }}</el-checkbox>
              </el-checkbox-group>
            </el-form-item>
          </el-col>
          <el-col v-if="rules.channels.includes('sms')" :xs="24" :sm="12" :lg="8">
            <el-form-item label="短信模板" :error="rules.sms_template_id ? '' : '请选择已审核通过的短信模板'">
              <el-select v-model="rules.sms_template_id" filterable style="width: 100%" placeholder="选择已审核短信模板">
                <el-option :value="0" label="不配置" />
                <el-option v-for="item in smsTemplates" :key="item.id" :value="Number(item.id)" :label="item.title" />
              </el-select>
            </el-form-item>
          </el-col>
        </el-row>
        <el-button size="small" type="primary" native-type="submit" :loading="saving">保存规则</el-button>
      </el-form>
    </el-card>

    <el-tabs v-model="activeTab" @tab-click="loadActiveTab">
      <el-tab-pane label="差异监控列表" name="list">
        <el-form size="small" style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px"
          @submit.native.prevent="filter('list')">
          <el-select v-model="tables.list.query.status" clearable placeholder="全部状态" @change="filter('list')">
            <el-option v-for="(label, status) in monitorStatuses" :key="status" :value="status" :label="label" />
          </el-select>
          <el-select v-model="tables.list.query.direction" clearable placeholder="全部方向" @change="filter('list')">
            <el-option v-for="(label, direction) in directions" :key="direction" :value="direction" :label="label" />
          </el-select>
          <el-select v-model="tables.list.query.supplier_id" clearable filterable placeholder="全部供应商" @change="filter('list')">
            <el-option v-for="item in suppliers" :key="item.id" :value="item.id" :label="item.name + ' · ' + item.type" />
          </el-select>
          <el-input v-model.trim="tables.list.query.keyword" clearable placeholder="域名 / IP / 产品 / 用户"
            maxlength="255" style="width: 210px" @clear="filter('list')" />
          <el-button native-type="submit">搜索</el-button>
        </el-form>
        <el-alert v-if="tables.list.error" :title="tables.list.error" type="error" :closable="false" />
        <el-table v-loading="tables.list.loading" :data="tables.list.rows" row-key="host_id" style="width: 100%"
          :default-sort="{prop: 'last_checked_at', order: 'descending'}" @sort-change="sortList">
          <el-table-column label="主机 ID" prop="host_id" width="100">
            <template slot-scope="{row}">
              <router-link v-if="row.uid" :to="{name: 'productInnerpage', query: {id: row.uid, hid: row.host_id}}"
                target="_blank" rel="noopener">{{ row.host_id }}</router-link>
              <span v-else>{{ row.host_id }}</span>
            </template>
          </el-table-column>
          <el-table-column label="产品 / 域名 / IP" min-width="190">
            <template slot-scope="{row}">
              <div>{{ row.product_name || '—' }}</div>
              <div>{{ row.domain }}</div>
              <div>{{ [row.dedicatedip, row.assignedips].filter(Boolean).join(' / ') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="客户" width="120">
            <template slot-scope="{row}">{{ row.username || row.uid || '—' }}</template>
          </el-table-column>
          <el-table-column label="供应商 / 接口" min-width="140">
            <template slot-scope="{row}">
              <div>{{ row.supplier_name || row.supplier_id || '—' }}</div>
              <div>{{ row.api_type }}</div>
            </template>
          </el-table-column>
          <el-table-column label="本地到期时间" width="175">
            <template slot-scope="{row}">{{ date(row.local_nextduedate) }}</template>
          </el-table-column>
          <el-table-column label="上游到期时间" width="175">
            <template slot-scope="{row}">{{ date(row.upstream_nextduedate) }}</template>
          </el-table-column>
          <el-table-column label="相差天数" prop="diff_days" sortable="custom" width="115">
            <template slot-scope="{row}">{{ ['error', 'out_of_scope'].includes(row.status) ? '—' : row.diff_days }}</template>
          </el-table-column>
          <el-table-column label="状态 / 方向" width="145">
            <template slot-scope="{row}">
              <el-tooltip v-if="row.status === 'error'" :content="row.last_error || monitorStatuses.error">
                <el-tag type="warning" size="small" tabindex="0">{{ monitorStatuses.error }}</el-tag>
              </el-tooltip>
              <el-tag v-else :type="row.direction === 'upstream_earlier' ? 'danger' : row.direction === 'local_earlier' ? 'warning' : 'success'"
                size="small">{{ directions[row.direction] || monitorStatuses[row.status] }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="提醒次数" prop="alert_count" width="90" />
          <el-table-column label="最近提醒时间" width="175">
            <template slot-scope="{row}">{{ date(row.last_alert_at) }}</template>
          </el-table-column>
          <el-table-column label="最近检测时间" prop="last_checked_at" sortable="custom" width="190">
            <template slot-scope="{row}">{{ date(row.last_checked_at) }}</template>
          </el-table-column>
        </el-table>
        <el-pagination style="white-space: normal; margin-top: 8px" layout="prev, pager, next, total"
          :pager-count="5" :total="tables.list.count" :page-size="tables.list.query.limit"
          :current-page="tables.list.query.page" @current-change="setPage('list', $event)" />
      </el-tab-pane>
      <el-tab-pane label="告警发送记录" name="logs" lazy>
        <el-form size="small" style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px">
          <el-select v-model="tables.logs.query.admin_id" clearable filterable placeholder="全部管理员" @change="filter('logs')">
            <el-option v-for="admin in admins" :key="admin.id" :value="Number(admin.id)" :label="adminName(admin)" />
          </el-select>
          <el-select v-model="tables.logs.query.channel" clearable placeholder="全部渠道" @change="filter('logs')">
            <el-option v-for="(label, channel) in channels" :key="channel" :value="channel" :label="label" />
          </el-select>
          <el-select v-model="tables.logs.query.status" clearable placeholder="全部发送状态" @change="filter('logs')">
            <el-option v-for="(label, status) in deliveryStatuses" :key="status" :value="status" :label="label" />
          </el-select>
        </el-form>
        <el-alert v-if="tables.logs.error" :title="tables.logs.error" type="error" :closable="false" />
        <el-table v-loading="tables.logs.loading" :data="tables.logs.rows" row-key="id" style="width: 100%">
          <el-table-column label="批次时间" width="175">
            <template slot-scope="{row}">{{ date(row.created_at) }}</template>
          </el-table-column>
          <el-table-column label="管理员" width="145">
            <template slot-scope="{row}">{{ adminName(admins.find(item => Number(item.id) === Number(row.admin_id))) || '#' + row.admin_id }}</template>
          </el-table-column>
          <el-table-column label="渠道" width="100">
            <template slot-scope="{row}">{{ channels[row.channel] || row.channel }}</template>
          </el-table-column>
          <el-table-column label="目标摘要" prop="target" width="150" />
          <el-table-column label="主机数 / ID" width="170">
            <template slot-scope="{row}">
              <div>{{ row.host_count }} 台</div>
              <div>{{ (row.host_ids || []).join(', ') }}{{ row.host_count > (row.host_ids || []).length ? ' …' : '' }}</div>
            </template>
          </el-table-column>
          <el-table-column label="发送状态" width="110">
            <template slot-scope="{row}">
              <el-tag :type="row.status === 'sent' ? 'success' : row.status === 'failed' ? 'danger' : 'info'"
                size="small">{{ deliveryStatuses[row.status] || row.status }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="失败原因 / 发送摘要" min-width="220">
            <template slot-scope="{row}">
              <div>{{ row.error_message || row.summary || '—' }}{{ !row.error_message && row.summary_truncated ? '…' : '' }}</div>
              <el-button v-if="row.error_message || row.summary_truncated || row.host_count > (row.host_ids || []).length"
                type="text" size="mini" @click="openLog(row.id)">查看完整记录</el-button>
            </template>
          </el-table-column>
          <el-table-column label="批次 ID" prop="batch_id" width="160" show-overflow-tooltip />
        </el-table>
        <el-pagination style="white-space: normal; margin-top: 8px" layout="prev, pager, next, total"
          :pager-count="5" :total="tables.logs.count" :page-size="tables.logs.query.limit"
          :current-page="tables.logs.query.page" @current-change="setPage('logs', $event)" />
      </el-tab-pane>
    </el-tabs>
    <el-dialog title="告警发送详情" :visible.sync="logDetail.visible" @close="closeLog"
      width="min(92vw, 680px)" append-to-body>
      <div v-loading="logDetail.loading" style="min-height: 48px">
        <el-alert v-if="logDetail.error" :title="logDetail.error" type="error" :closable="false" />
        <div v-if="logDetail.row" style="max-height: 55vh; overflow: auto; overflow-wrap: anywhere">
          <div>{{ logDetail.row.host_count }} 台主机</div>
          <div>{{ logDetail.row.host_ids.join(', ') }}</div>
          <p v-if="logDetail.row.error_message">{{ logDetail.row.error_message }}</p>
          <div style="white-space: pre-wrap">{{ logDetail.row.summary }}</div>
        </div>
      </div>
    </el-dialog>
  </section>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const client = requireModule('a27e').a;
  const table = query => ({
    rows: [], count: 0, error: '', loading: false, requestId: 0,
    query: {page: 1, limit: 20, ...query}
  });
  const editableRules = ({enabled, frequency, diff_days, direction, max_alerts, host_statuses, admin_ids, channels, sms_template_id}) => ({
    enabled: Number(enabled), frequency, diff_days, direction, max_alerts, host_statuses,
    admin_ids: admin_ids.map(Number), channels, sms_template_id: Number(sms_template_id)
  });
  const requestOptions = {localStatuses: [401, 409]};
  async function api(action, {query, body} = {}) {
    const url = 'upstream_expiry_monitor/' + action;
    const {data: response} = body === undefined
      ? await client.get(url, {...requestOptions, params: query})
      : await client.post(url, body, requestOptions);
    if (response.status !== 200) {
      const error = new Error(response.msg || (response.status === 401 ? '没有此操作权限' : '请求失败'));
      error.status = response.status;
      throw error;
    }
    return response.data;
  }

  exports.default = {
    data() {
      return {
        rules: null, lastRun: {}, admins: [], smsTemplates: [], suppliers: [], hostStatuses: [],
        loadingConfig: false, saving: false, running: false, configError: '', activeTab: 'list',
        channels: {email: '邮件', sms: '短信', webhook: 'Webhook'},
        monitorStatuses: {mismatch: '存在差异', normal: '正常', error: '拉取失败', out_of_scope: '已退出监控'},
        directions: {upstream_earlier: '上游更早', local_earlier: '本地更早'},
        deliveryStatuses: {sent: '已发送', failed: '失败', skipped: '已跳过'},
        logDetail: {visible: false, loading: false, requestId: 0, row: null, error: ''},
        tables: {
          list: table({status: '', direction: '', supplier_id: '', keyword: '', order: 'last_checked_at', sort: 'desc'}),
          logs: table({admin_id: '', channel: '', status: ''})
        }
      };
    },
    mounted() {
      this.loadConfig();
      this.loadTable('list');
    },
    methods: {
      date(value) {
        return Number(value) > 0 ? new Date(Number(value) * 1000).toLocaleString() : '—';
      },
      adminName(admin) {
        if (!admin) return '';
        return admin.user_nickname && admin.user_nickname !== admin.user_login
          ? admin.user_nickname + ' (' + admin.user_login + ')' : admin.user_login;
      },
      async loadConfig() {
        this.loadingConfig = true;
        this.configError = '';
        try {
          const data = await api('config');
          this.rules = editableRules(data.config);
          this.lastRun = data.last_run;
          this.admins = data.admins;
          this.smsTemplates = data.sms_templates;
          this.suppliers = data.suppliers;
          this.hostStatuses = data.host_status_options;
        } catch (error) {
          this.configError = error.message;
        } finally {
          this.loadingConfig = false;
        }
      },
      async save() {
        if (this.saving || !this.rules) return;
        if (!this.rules.host_statuses.length || ![this.rules.diff_days, this.rules.max_alerts].every(Number.isSafeInteger)) {
          this.$message.error('请选择产品状态，并填写有效的天数阈值和提醒次数');
          return;
        }
        this.saving = true;
        this.configError = '';
        try {
          this.rules = editableRules(await api('config', {body: editableRules(this.rules)}));
          this.$message.success('规则已保存');
        } catch (error) {
          this.configError = error.message;
        } finally {
          this.saving = false;
        }
      },
      async run() {
        if (this.running) return;
        this.running = true;
        try {
          const summary = await api('run', {body: {}});
          this.lastRun = summary;
          const {sent, failed, skipped} = summary.delivery;
          const deferred = summary.skipped ? '，延期检测 ' + summary.skipped + ' 台主机' : '';
          this.$message.success('巡检完成，告警发送 ' + sent + '，失败 ' + failed + '，跳过 ' + skipped + deferred);
          await Promise.all([this.loadTable('list'), this.loadTable('logs')]);
        } catch (error) {
          if (error.status === 409) this.$message.warning(error.message);
          else this.$message.error(error.message);
        } finally {
          this.running = false;
        }
      },
      async loadTable(name) {
        const table = this.tables[name];
        const requestId = ++table.requestId;
        table.loading = true;
        table.error = '';
        try {
          const query = Object.fromEntries(Object.entries(table.query).filter(([, value]) => value !== ''));
          const data = await api(name, {query});
          if (requestId !== table.requestId) return;
          table.rows = data.list;
          table.count = data.count;
        } catch (error) {
          if (requestId === table.requestId) table.error = error.message;
        } finally {
          if (requestId === table.requestId) table.loading = false;
        }
      },
      async openLog(id) {
        const detail = this.logDetail;
        const requestId = ++detail.requestId;
        Object.assign(detail, {visible: true, loading: true, row: null, error: ''});
        try {
          const row = await api('logs', {query: {id}});
          if (requestId === detail.requestId) detail.row = row;
        } catch (error) {
          if (requestId === detail.requestId) detail.error = error.message;
        } finally {
          if (requestId === detail.requestId) detail.loading = false;
        }
      },
      closeLog() {
        const detail = this.logDetail;
        Object.assign(detail, {requestId: detail.requestId + 1, loading: false, row: null, error: ''});
      },
      loadActiveTab() {
        this.loadTable(this.activeTab);
      },
      filter(name) {
        this.tables[name].query.page = 1;
        return this.loadTable(name);
      },
      setPage(name, page) {
        if (this.tables[name].query.page === page) return;
        this.tables[name].query.page = page;
        return this.loadTable(name);
      },
      sortList({prop, order}) {
        const query = this.tables.list.query;
        const column = order ? prop : 'last_checked_at';
        const direction = order === 'ascending' ? 'asc' : 'desc';
        if (query.order === column && query.sort === direction) return;
        Object.assign(query, {order: column, sort: direction});
        return this.filter('list');
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
