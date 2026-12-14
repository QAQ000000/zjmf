<template>
  <section v-loading="loading" aria-label="缓存与运行状态">
    <el-row type="flex" justify="space-between" align="middle" class="runtime-status-heading">
      <h2>缓存与运行状态</h2>
      <div>
        <el-button size="small" :disabled="loading || refreshing" @click="load">刷新状态</el-button>
        <el-button v-if="status && status.can_refresh" type="primary" size="small"
          :loading="refreshing" :disabled="loading" @click="refresh">刷新站点缓存</el-button>
      </div>
    </el-row>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-row v-if="status" :gutter="20">
      <el-col :xs="24" :sm="12">
        <el-card shadow="never" style="margin-bottom: 16px">
          <strong slot="header">Redis</strong>
          <el-tag size="small" :type="tag(status.redis.status)">{{ labels[status.redis.status] }}</el-tag>
          <dl>
            <dt>缓存驱动</dt>
            <dd>{{ status.cache_driver }}</dd>
            <template v-if="status.redis.status === 'connected'">
              <dt>连接耗时</dt>
              <dd>{{ status.redis.latency_ms }} ms</dd>
              <dt>已用内存</dt>
              <dd>{{ memory(status.redis.used_bytes) }}</dd>
              <dt>内存上限</dt>
              <dd>{{ status.redis.limit_bytes === 0 ? '不限' : memory(status.redis.limit_bytes) }}</dd>
            </template>
          </dl>
        </el-card>
      </el-col>
      <el-col :xs="24" :sm="12">
        <el-card shadow="never">
          <strong slot="header">OPcache（当前节点）</strong>
          <el-tag size="small" :type="tag(status.opcache.status)">{{ labels[status.opcache.status] }}</el-tag>
          <dl v-if="status.opcache.status === 'running'">
            <dt>已用 / 总内存</dt>
            <dd>{{ memory(status.opcache.used_bytes) }} / {{ memory(status.opcache.total_bytes) }}</dd>
            <dt>缓存脚本</dt>
            <dd>{{ status.opcache.cached_scripts }}</dd>
            <dt>命中率</dt>
            <dd>{{ status.opcache.hit_rate }}%</dd>
          </dl>
        </el-card>
      </el-col>
    </el-row>
    <el-card v-if="status" shadow="never" class="runtime-processes-card" style="margin-top: 16px">
      <el-row slot="header" type="flex" justify="space-between" align="middle" style="flex-wrap: wrap; gap: 8px">
        <strong>进程守护（当前节点）</strong>
        <small v-if="processes.checked_at">采集时间 {{ checkedAt(processes.checked_at) }}</small>
      </el-row>
      <el-table v-if="processes.status === 'available'" :data="processes.items" size="small">
        <el-table-column label="进程" min-width="100">
          <template slot-scope="{row}">{{ processLabels[row.kind] }}</template>
        </el-table-column>
        <el-table-column prop="supervised" label="Supervisor" min-width="84" align="center" />
        <el-table-column prop="other" label="其他运行" min-width="76" align="center" />
      </el-table>
      <el-tag v-else size="small" :type="tag(processes.status)">{{ labels[processes.status] }}</el-tag>
    </el-card>
    <el-card v-if="status" shadow="never" style="margin-top: 16px">
      <strong slot="header">任务队列<span v-if="queue.driver">（{{ queue.driver }}）</span></strong>
      <el-table v-if="queue.available" :data="queue.queues" size="small" empty-text="无队列">
        <el-table-column prop="name" label="队列" min-width="110" />
        <el-table-column label="待处理" min-width="72" align="center">
          <template slot-scope="{row}">{{ queueValue(row.pending) }}</template>
        </el-table-column>
        <el-table-column label="延迟" min-width="72" align="center">
          <template slot-scope="{row}">{{ queueValue(row.delayed) }}</template>
        </el-table-column>
        <el-table-column label="已预留" min-width="72" align="center">
          <template slot-scope="{row}">{{ queueValue(row.reserved) }}</template>
        </el-table-column>
        <el-table-column :label="queue.driver === 'redis' ? '队首等待（估算）' : '最久等待'" min-width="128" align="center">
          <template slot-scope="{row}">{{ queueWait(row) }}</template>
        </el-table-column>
      </el-table>
      <el-tag v-else size="small" type="warning">状态不可读</el-tag>
    </el-card>
    <el-card v-if="status" shadow="never" style="margin-top: 16px">
      <strong slot="header">履约与每日任务</strong>
      <dl>
        <dt>队列滞留</dt>
        <dd>{{ operations.stalled_queued == null ? '不可用' : operations.stalled_queued }}</dd>
        <dt>履约失败</dt>
        <dd>{{ operations.failed_fulfillment == null ? '不可用' : operations.failed_fulfillment }}</dd>
        <dt>今日失败步骤</dt>
        <dd>{{ operations.failed_daily_steps == null ? '不可用' : operations.failed_daily_steps }}</dd>
      </dl>
    </el-card>
    <el-card v-if="status" shadow="never" style="margin-top: 16px">
      <strong slot="header">通知失败（近 24 小时）</strong>
      <dl>
        <dt>邮件</dt>
        <dd>{{ notificationFailures.mail == null ? '不可用' : notificationFailures.mail }}</dd>
        <dt>短信</dt>
        <dd>{{ notificationFailures.sms == null ? '不可用' : notificationFailures.sms }}</dd>
        <dt>机器人</dt>
        <dd>{{ notificationFailures.bot == null ? '不可用' : notificationFailures.bot }}</dd>
      </dl>
    </el-card>
  </section>
</template>

<style scoped>
.runtime-status-heading {
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
}
h2 {
  margin: 0;
}
dl {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 8px 16px;
  margin-bottom: 0;
}
dt {
  color: #606266;
}
dd {
  margin: 0;
}
</style>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const request = requireModule('a27e').a;
  const labels = {
    unused: '未用于缓存', connected: '已连接', unreachable: '连接失败',
    missing: '未安装', disabled: '未启用', running: '运行中',
    unavailable: '状态不可读', stale: '状态已过期'
  };
  const processLabels = {
    queue: '队列 Worker', bot_queue: '机器人队列', bot_poll: '机器人轮询'
  };
  async function fetchData(url, method = 'get') {
    const {data} = await request({url, method, localStatuses: [400, 401]});
    if (Number(data.status) !== 200) throw new Error(data.msg || '请求失败');
    return data;
  }
  exports.default = {
    data() { return {status: null, labels, processLabels, error: '', loading: false, refreshing: false}; },
    computed: {
      processes() { return this.status?.processes || {status: 'unavailable'}; },
      queue() { return this.status?.queue || {available: false}; },
      operations() { return this.status?.operations || {}; },
      notificationFailures() { return this.status?.notification_failures || {}; }
    },
    created() { this.load(); },
    methods: {
      tag(status) {
        if (status === 'connected' || status === 'running') return 'success';
        return ['unreachable', 'unavailable', 'stale'].includes(status) ? 'warning' : 'info';
      },
      memory(bytes) { return bytes == null ? '不可用' : (bytes / 1048576).toFixed(2) + ' MiB'; },
      queueValue(count) { return count == null ? '未知' : count; },
      queueWait(row) {
        if (row.oldest_wait_seconds != null) return row.oldest_wait_seconds + ' 秒';
        return row.pending === 0 ? '无待处理' : '未知';
      },
      checkedAt(value) { return new Date(value).toLocaleString('zh-CN', {hour12: false}); },
      async load() {
        if (this.loading) return;
        this.loading = true;
        this.error = '';
        try {
          this.status = (await fetchData('system/runtime-status')).data;
        } catch (error) {
          if (!error.__CANCEL__) this.error = error.message;
        } finally {
          this.loading = false;
        }
      },
      async refresh() {
        if (this.refreshing) return;
        this.refreshing = true;
        try {
          await this.$confirm('确定刷新站点缓存？', '刷新站点缓存', {type: 'warning'});
          const response = await fetchData('system/refresh-site-cache', 'post');
          this.$message.success(response.msg);
          await this.load();
        } catch (error) {
          if (error !== 'cancel' && error !== 'close' && !error.__CANCEL__) this.$message.error(error.message);
        } finally {
          this.refreshing = false;
        }
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
