<template>
  <section data-testid="bot-deliveries">
    <div style="display:flex;align-items:center;justify-content:space-between"><h2>机器人投递日志</h2><router-link to="/bot-channels">渠道配置</router-link></div>
    <el-form inline size="small" @submit.native.prevent="filter">
      <el-form-item><el-select v-model="query.platform" clearable placeholder="全部平台" @change="filter">
        <el-option v-for="row in channels" :key="row.platform" :value="row.platform" :label="row.label" />
      </el-select></el-form-item>
      <el-form-item><el-select v-model="query.status" clearable placeholder="全部状态" @change="filter">
        <el-option v-for="(label, key) in statuses" :key="key" :value="key" :label="label" />
      </el-select></el-form-item>
      <el-form-item><el-button native-type="submit" :loading="loading">刷新</el-button></el-form-item>
    </el-form>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-table v-loading="loading" :data="rows" row-key="id">
      <el-table-column label="时间" width="175"><template slot-scope="{row}">{{ date(row.created_at) }}</template></el-table-column>
      <el-table-column label="平台" prop="platform" width="110" />
      <el-table-column label="接收账号" min-width="130"><template slot-scope="{row}">{{ row.owner_type === 'admin' ? '管理员' : '客户' }} #{{ row.owner_id }}</template></el-table-column>
      <el-table-column label="模板" min-width="160"><template slot-scope="{row}">{{ row.template_name || row.event_key || '测试消息' }}</template></el-table-column>
      <el-table-column label="状态" width="100"><template slot-scope="{row}">{{ statuses[row.status] || row.status }}</template></el-table-column>
      <el-table-column label="尝试次数" prop="attempts" width="100" />
      <el-table-column label="错误" prop="last_error" min-width="200" show-overflow-tooltip />
    </el-table>
    <el-pagination layout="prev, pager, next, total" :total="total" :page-size="query.limit" :current-page="query.page" @current-change="page" />
  </section>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const api = requireModule('bot-api').request;
  exports.default = {
    data() { return {rows: [], channels: [], total: 0, loading: false, error: '', requestId: 0,
      query: {page: 1, limit: 20, platform: '', status: ''}, statuses: {pending: '待发送', queued: '已入队', sending: '发送中', sent: '已发送', failed: '失败', skipped: '已跳过'}}; },
    async created() {
      this.load();
      try { this.channels = await api('bots/channels'); } catch (error) { if (!error.__CANCEL__) this.error = error.message; }
    },
    beforeDestroy() { this.requestId++; },
    methods: {
      date(value) { return Number(value) > 0 ? new Date(Number(value) * 1000).toLocaleString() : '—'; },
      filter() { this.query.page = 1; return this.load(); },
      page(value) { this.query.page = value; return this.load(); },
      async load() {
        const id = ++this.requestId; this.loading = true; this.error = '';
        try {
          const query = Object.fromEntries(Object.entries(this.query).filter(([, value]) => value !== ''));
          const data = await api('bots/deliveries', 'get', query);
          if (id === this.requestId) { this.rows = data.list; this.total = Number(data.total); }
        }
        catch (error) { if (id === this.requestId && !error.__CANCEL__) this.error = error.message; }
        finally { if (id === this.requestId) this.loading = false; }
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
