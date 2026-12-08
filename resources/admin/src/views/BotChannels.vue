<template>
  <section data-testid="bot-channels">
    <div style="display:flex;align-items:center;justify-content:space-between">
      <h2>机器人渠道</h2><router-link to="/bot-deliveries">投递日志</router-link>
    </div>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-table v-loading="loading" :data="channels" row-key="platform">
      <el-table-column label="平台" prop="label" min-width="120" />
      <el-table-column label="机器人" min-width="160">
        <template slot-scope="{row}">{{ row.username ? '@' + row.username : '未配置' }}</template>
      </el-table-column>
      <el-table-column label="接收方式" width="120">
        <template slot-scope="{row}">{{ row.mode === 'webhook' ? 'Webhook' : '轮询' }}</template>
      </el-table-column>
      <el-table-column label="启用" width="100">
        <template slot-scope="{row}"><el-switch :value="row.enabled" :disabled="busy || !row.configured" @change="toggle(row, $event)" /></template>
      </el-table-column>
      <el-table-column label="操作" width="180">
        <template slot-scope="{row}">
          <el-button type="text" :disabled="busy || row.enabled" @click="edit(row)">配置</el-button>
          <el-button type="text" :disabled="busy || !row.enabled" @click="test(row)">测试</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-dialog :title="(form.label || '') + ' 配置'" :visible.sync="dialog" width="min(92vw, 520px)" append-to-body @closed="form.token = ''">
      <el-form label-position="top" size="small" @submit.native.prevent="save">
        <el-form-item label="Bot Token">
          <el-input v-model.trim="form.token" show-password autocomplete="off" :placeholder="form.configured ? '留空保留现值' : ''" />
        </el-form-item>
        <el-form-item label="接收方式">
          <el-radio-group v-model="form.mode"><el-radio label="polling">轮询</el-radio><el-radio label="webhook">Webhook</el-radio></el-radio-group>
        </el-form-item>
        <el-form-item v-if="form.mode === 'webhook'" label="Webhook URL">
          <el-input v-model.trim="form.webhook_url" placeholder="https://" />
        </el-form-item>
        <el-alert v-if="saveError" :title="saveError" type="error" :closable="false" />
        <el-button type="primary" native-type="submit" :loading="busy">保存</el-button>
      </el-form>
    </el-dialog>
  </section>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const api = requireModule('bot-api').request;
  exports.default = {
    data() { return {channels: [], error: '', loading: false, busy: false, dialog: false, form: {}, saveError: '', requestId: 0}; },
    created() { this.load(); },
    beforeDestroy() { this.requestId++; },
    methods: {
      async load() {
        const id = ++this.requestId; this.loading = true; this.error = '';
        try { const rows = await api('bots/channels'); if (id === this.requestId) this.channels = rows; }
        catch (error) { if (id === this.requestId && !error.__CANCEL__) this.error = error.message; }
        finally { if (id === this.requestId) this.loading = false; }
      },
      edit(row) {
        this.form = {platform: row.platform, label: row.label, configured: row.configured, token: '', mode: row.mode || 'polling', webhook_url: row.webhook_url || ''};
        this.saveError = ''; this.dialog = true;
      },
      async save() {
        if (this.busy) return;
        if (!this.form.configured && !this.form.token) { this.saveError = '请输入 Bot Token'; return; }
        this.busy = true; this.saveError = '';
        try {
          await api('bots/channels/' + this.form.platform, 'put', {
            ...(this.form.token ? {token: this.form.token} : {}), mode: this.form.mode,
            ...(this.form.mode === 'webhook' ? {webhook_url: this.form.webhook_url} : {})
          });
          this.form.token = ''; this.dialog = false; await this.load();
        } catch (error) { if (!error.__CANCEL__) this.saveError = error.message; }
        finally { this.busy = false; }
      },
      async toggle(row, enabled) {
        if (this.busy) return;
        this.busy = true;
        try { await api('bots/channels/' + row.platform + '/toggle', 'post', {enabled}); await this.load(); }
        catch (error) { if (!error.__CANCEL__) this.$message.error(error.message); }
        finally { this.busy = false; }
      },
      async test(row) {
        if (this.busy) return;
        this.busy = true;
        try { await api('bots/channels/' + row.platform + '/test', 'post'); this.$message.success('测试消息已提交'); }
        catch (error) { if (!error.__CANCEL__) this.$message.error(error.message); }
        finally { this.busy = false; }
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
