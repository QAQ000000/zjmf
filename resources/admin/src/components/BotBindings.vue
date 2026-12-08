<template>
  <section v-loading="loading" class="bot-bindings" data-testid="bot-bindings">
    <h3>机器人绑定</h3>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-table :data="channels" row-key="platform" empty-text="暂无可用渠道">
      <el-table-column label="渠道" prop="label" min-width="100" />
      <el-table-column label="账号" min-width="150">
        <template slot-scope="{row}">{{ row.binding ? row.binding.display_name : '未绑定' }}</template>
      </el-table-column>
      <el-table-column label="接收通知" width="100">
        <template slot-scope="{row}">
          <el-switch v-if="row.binding" :value="row.binding.enabled" :disabled="busy || !row.enabled"
            @change="update(row, {enabled: $event})" />
          <span v-else>—</span>
        </template>
      </el-table-column>
      <el-table-column label="通知类型" min-width="230">
        <template slot-scope="{row}">
          <el-checkbox-group v-if="row.binding" :value="selected(row.binding.preferences)" :disabled="busy || !row.enabled"
            @input="update(row, {preferences: preferences($event)})">
            <el-checkbox v-for="(label, key) in categories" :key="key" :label="key">{{ label }}</el-checkbox>
          </el-checkbox-group>
          <span v-else>—</span>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="180">
        <template slot-scope="{row}">
          <el-button v-if="!row.binding" type="text" :disabled="busy || !row.enabled" @click="bind(row)">绑定</el-button>
          <template v-else>
            <el-button type="text" :disabled="busy || !row.enabled" @click="test(row)">测试</el-button>
            <el-button type="text" :disabled="busy" @click="unbind(row)">解绑</el-button>
          </template>
          <el-tag v-if="!row.enabled" size="mini" type="info">渠道已停用</el-tag>
        </template>
      </el-table-column>
    </el-table>
    <el-dialog title="绑定机器人" :visible.sync="dialog" width="min(92vw, 460px)" append-to-body @close="close">
      <template v-if="challenge">
        <a :href="challenge.url" target="_blank" rel="noopener noreferrer" class="el-button el-button--primary el-button--small">打开 {{ activeLabel }}</a>
        <p>{{ statusLabel }}</p>
        <p v-if="challenge.display_name">{{ challenge.display_name }}</p>
        <el-button v-if="challenge.status === 'verified'" type="primary" size="small" :loading="busy" @click="confirm">确认绑定</el-button>
      </template>
      <el-alert v-if="challengeError" :title="challengeError" type="error" :closable="false" />
    </el-dialog>
  </section>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const api = requireModule('bot-api').request;
  const categories = {order: '订单', ticket: '工单', product: '产品', security: '账号安全'};
  exports.default = {
    data() {
      return {channels: [], loading: false, busy: false, error: '', categories,
        dialog: false, challenge: null, activeLabel: '', challengeError: '', requestId: 0, disposed: false};
    },
    computed: {
      statusLabel() {
        return {pending: '等待机器人验证', verified: '请确认绑定账号', confirmed: '已绑定', expired: '绑定已过期', cancelled: '绑定已失效'}[this.challenge?.status] || '';
      }
    },
    created() { this.load(); },
    beforeDestroy() { this.disposed = true; this.close(); this.requestId++; },
    methods: {
      async load() {
        const requestId = ++this.requestId;
        this.loading = true; this.error = '';
        try {
          const rows = await api('me/bots/bindings');
          if (requestId === this.requestId) this.channels = rows;
        } catch (error) { if (requestId === this.requestId && !error.__CANCEL__) this.error = error.message; }
        finally { if (requestId === this.requestId) this.loading = false; }
      },
      selected(values = {}) { return Object.keys(categories).filter(key => values[key]); },
      preferences(selected) { return Object.fromEntries(Object.keys(categories).map(key => [key, selected.includes(key)])); },
      async action(callback) {
        if (this.busy || this.disposed) return false;
        this.busy = true;
        try { await callback(); return true; }
        catch (error) { if (!error.__CANCEL__) this.$message.error(error.message); return false; }
        finally { this.busy = false; }
      },
      async bind(row) {
        await this.action(async () => {
          const data = await api('me/bots/' + row.platform + '/challenges', 'post');
          if (this.disposed) return;
          this.challenge = {...data, status: 'pending'}; this.activeLabel = row.label; this.challengeError = ''; this.dialog = true;
          this.schedule();
        });
      },
      schedule() {
        clearTimeout(this.pollTimer);
        if (this.dialog && this.challenge?.status === 'pending') this.pollTimer = setTimeout(() => this.poll(), 2000);
      },
      async poll() {
        if (!this.dialog || !this.challenge) return;
        const id = this.challenge.id;
        try {
          const data = await api('me/bots/challenges/' + id);
          if (this.dialog && this.challenge?.id === id) { this.challenge = {...this.challenge, ...data}; this.schedule(); }
        } catch (error) {
          if (this.dialog && this.challenge?.id === id && !error.__CANCEL__) this.challengeError = error.message;
        }
      },
      async confirm() {
        const id = this.challenge?.id;
        await this.action(async () => {
          await api('me/bots/challenges/' + id + '/confirm', 'post');
          this.dialog = false; this.close(); await this.load();
        });
      },
      close() { clearTimeout(this.pollTimer); this.challenge = null; this.challengeError = ''; },
      async update(row, changes) {
        await this.action(async () => {
          await api('me/bots/' + row.platform + '/binding', 'put', {
            enabled: Boolean(row.binding.enabled), preferences: row.binding.preferences, ...changes
          });
          await this.load();
        });
      },
      async unbind(row) {
        try { await this.$confirm('解除 ' + row.label + ' 绑定？', '确认解绑', {type: 'warning'}); }
        catch { return; }
        await this.action(async () => { await api('me/bots/' + row.platform + '/binding', 'delete'); await this.load(); });
      },
      async test(row) {
        await this.action(async () => { await api('me/bots/' + row.platform + '/test', 'post'); this.$message.success('测试消息已提交'); });
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
