<template>
  <section aria-label="Agent 接入" data-testid="agent-integration" v-loading="loading">
    <header class="agent-actions">
      <h2>Agent 接入</h2>
      <div v-if="settings" class="agent-actions">
        <span id="agent-enabled-label">启用</span>
        <el-switch :value="settings.enabled" :disabled="busy" aria-labelledby="agent-enabled-label"
          data-testid="agent-enabled" @change="toggle" />
      </div>
    </header>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />

    <el-tabs v-if="settings" v-model="tab" @tab-click="selectTab">
      <el-tab-pane label="Token" name="tokens">
        <div class="agent-actions agent-toolbar">
          <el-button type="primary" size="small" :disabled="busy" @click="edit()">创建 Token</el-button>
          <el-button size="small" :disabled="!prompt" @click="installationVisible = true">安装提示词</el-button>
        </div>
        <el-table :data="settings.tokens" row-key="id" data-testid="agent-tokens">
          <el-table-column prop="name" label="名称" min-width="140" />
          <el-table-column label="管理员" min-width="135">
            <template slot-scope="{row}">{{ row.admin_name || '#' + row.admin_id }}</template>
          </el-table-column>
          <el-table-column label="授权 IP" min-width="165" show-overflow-tooltip>
            <template slot-scope="{row}">{{ row.ips.join('、') }}</template>
          </el-table-column>
          <el-table-column label="授权工具" min-width="160" show-overflow-tooltip>
            <template slot-scope="{row}">{{ row.tools.map(toolLabel).join('、') }}</template>
          </el-table-column>
          <el-table-column label="有效期至" width="170">
            <template slot-scope="{row}">{{ date(row.expires_at) }}</template>
          </el-table-column>
          <el-table-column label="状态" width="105">
            <template slot-scope="{row}">{{ tokenStatus(row) }}</template>
          </el-table-column>
          <el-table-column label="操作" width="155">
            <template slot-scope="{row}">
              <template v-if="!row.revoked_at">
                <el-button type="text" :disabled="busy" @click="edit(row)">编辑</el-button>
                <el-button type="text" :disabled="busy || expired(row)" @click="changeToken(row, 'rotate')">轮换</el-button>
                <el-button type="text" :disabled="busy" @click="changeToken(row, 'revoke')">撤销</el-button>
              </template>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>
      <el-tab-pane label="调用记录" name="audit" lazy>
        <div class="agent-toolbar">
          <el-button size="small" :loading="auditLoading" @click="loadAudit(auditPage)">刷新</el-button>
        </div>
        <el-alert v-if="auditError" :title="auditError" type="error" :closable="false" />
        <el-table v-loading="auditLoading" :data="audit" row-key="id" data-testid="agent-audit">
          <el-table-column label="时间" width="170">
            <template slot-scope="{row}">{{ date(row.created_at) }}</template>
          </el-table-column>
          <el-table-column label="Token" min-width="120">
            <template slot-scope="{row}">{{ tokenName(row.credential_id) }}</template>
          </el-table-column>
          <el-table-column label="管理员" min-width="125">
            <template slot-scope="{row}">{{ adminName(row.admin_id) }}</template>
          </el-table-column>
          <el-table-column label="工具" min-width="150">
            <template slot-scope="{row}">{{ toolLabel(row.tool) }}</template>
          </el-table-column>
          <el-table-column prop="resource_id" label="目标 ID" width="100" />
          <el-table-column prop="ip" label="来源 IP" min-width="145" show-overflow-tooltip />
          <el-table-column label="结果" min-width="105" show-overflow-tooltip>
            <template slot-scope="{row}">{{ auditLabels[row.outcome] || row.outcome }}</template>
          </el-table-column>
          <el-table-column prop="request_id" label="请求 ID" min-width="130" show-overflow-tooltip />
        </el-table>
        <el-pagination v-if="auditTotal > auditLimit" layout="prev, pager, next, total"
          :current-page="auditPage" :page-size="auditLimit" :total="auditTotal" @current-change="loadAudit" />
      </el-tab-pane>
    </el-tabs>

    <el-dialog :title="form.id ? '编辑 Token' : '创建 Token'" :visible.sync="editorVisible"
      :close-on-click-modal="false" :close-on-press-escape="!busy" :show-close="!busy"
      width="min(92vw, 560px)" append-to-body>
      <el-form v-if="settings" label-position="top" size="small" @submit.native.prevent="save">
        <el-form-item label="名称" required>
          <el-input v-model.trim="form.name" maxlength="80" data-testid="agent-token-name" />
        </el-form-item>
        <el-form-item label="管理员" required>
          <span v-if="form.id">{{ form.admin_name || '#' + form.admin_id }}</span>
          <el-select v-else v-model="form.admin_id" filterable placeholder="选择管理员" class="agent-field"
            data-testid="agent-token-owner">
            <el-option v-for="admin in settings.admins" :key="admin.id" :value="admin.id" :label="admin.name" />
          </el-select>
        </el-form-item>
        <el-form-item label="授权 IP" required>
          <el-input v-model="form.ips" type="textarea" :rows="3" placeholder="IPv4、IPv6 或 CIDR，每行一项"
            data-testid="agent-token-ips" />
        </el-form-item>
        <el-form-item label="授权工具" required>
          <el-select v-model="form.tools" multiple placeholder="选择授权工具" class="agent-field"
            data-testid="agent-token-tools">
            <el-option v-for="tool in settings.tools" :key="tool.id" :value="tool.id" :label="tool.label" />
          </el-select>
        </el-form-item>
        <el-form-item label="有效期至" required>
          <el-date-picker v-model="form.expiry" type="datetime" value-format="timestamp" data-testid="agent-token-expiry" />
        </el-form-item>
        <el-alert v-if="formError" :title="formError" type="error" :closable="false" />
        <div class="agent-dialog-actions">
          <el-button :disabled="busy" @click="editorVisible = false">取消</el-button>
          <el-button type="primary" native-type="submit" :loading="busy">保存</el-button>
        </div>
      </el-form>
    </el-dialog>

    <el-dialog title="Token（仅显示一次）" :visible.sync="tokenVisible" width="min(92vw, 540px)"
      :close-on-click-modal="false" append-to-body @close="disclosedToken = ''">
      <el-input :value="disclosedToken" readonly autocomplete="off" data-testid="agent-issued-token" />
      <div slot="footer">
        <el-button @click="tokenVisible = false">关闭</el-button>
        <el-button v-clipboard="disclosedToken" v-clipboard:success="copied" v-clipboard:error="copyFailed"
          type="primary">复制 Token</el-button>
      </div>
    </el-dialog>

    <el-dialog title="安装提示词" :visible.sync="installationVisible" width="min(92vw, 660px)" append-to-body>
      <el-select v-model="platform" aria-label="Agent 平台" size="small" data-testid="agent-platform">
        <el-option v-for="client in platforms" :key="client.id" :value="client.id" :label="client.label" />
      </el-select>
      <el-input class="agent-prompt" :value="prompt" type="textarea" :rows="10" readonly data-testid="agent-prompt" />
      <div slot="footer">
        <el-button v-clipboard="prompt" v-clipboard:success="copied" v-clipboard:error="copyFailed"
          type="primary" :disabled="!prompt">复制安装提示词</el-button>
      </div>
    </el-dialog>
  </section>
</template>

<style scoped>
.agent-actions { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
.agent-actions h2 { margin: 0; }
.agent-toolbar { justify-content: flex-start; margin-bottom: 12px; }
.agent-field { width: 100%; }
.agent-dialog-actions { margin-top: 12px; text-align: right; }
.agent-prompt { margin-top: 12px; }
</style>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const request = requireModule('a27e').a;
  const url = 'system/agent-integration';
  const platforms = [
    {id: 'codex', label: 'Codex'}, {id: 'claude_code', label: 'Claude Code'}, {id: 'dsh', label: 'DeepSeek Harness'}
  ];
  const auditLabels = {
    success: '成功', replayed: '已去重', forbidden: '拒绝', invalid_request: '参数错误',
    not_found: '目标不存在', idempotency_conflict: '冲突', upgrade_required: '需要升级', server_error: '失败'
  };
  const failure = data => data?.msg || Object.values(data?.errors || {})[0]?.[0] || data?.message || '请求失败';

  async function api(path = '', method = 'get', payload) {
    let response;
    try {
      response = await request({url: url + path, method, [method === 'get' ? 'params' : 'data']: payload,
        localStatuses: [400, 401, 403, 404, 409, 422]});
    } catch (error) {
      if (error.response) throw new Error(failure(error.response.data));
      throw error;
    }
    if (Number(response.data.status) !== 200) throw new Error(failure(response.data));
    return response.data.data;
  }

  exports.default = {
    data() {
      return {
        settings: null, loading: false, busy: false, error: '', tab: 'tokens', destroyed: false,
        editorVisible: false, form: {}, formError: '', tokenVisible: false, disclosedToken: '',
        platforms, platform: 'codex', installationVisible: false,
        audit: [], auditPage: 1, auditLimit: 20, auditTotal: 0, auditLoading: false, auditError: '', auditLabels
      };
    },
    computed: {
      prompt() { return this.settings?.installation?.[this.platform] || ''; }
    },
    created() { this.load(); },
    beforeDestroy() { this.destroyed = true; this.disclosedToken = ''; },
    methods: {
      date(value) { return value ? new Date(value).toLocaleString() : ''; },
      toolLabel(id) { return this.settings.tools.find(tool => tool.id === id)?.label || id; },
      tokenName(id) { return this.settings.tokens.find(token => token.id === id)?.name || (id ? '#' + id : ''); },
      adminName(id) {
        return this.settings.admins.find(admin => admin.id === id)?.name ||
          this.settings.tokens.find(token => token.admin_id === id)?.admin_name || (id ? '#' + id : '');
      },
      expired(row) { return Date.parse(row.expires_at) <= Date.now(); },
      tokenStatus(row) {
        if (row.revoked_at) return '已撤销';
        if (this.expired(row)) return '已过期';
        return row.admin_active === false ? '管理员停用' : '有效';
      },
      copied() { this.$message.success('已复制'); },
      copyFailed() { this.$message.error('复制失败'); },
      selectTab(tab) { if (tab.name === 'audit') this.loadAudit(this.auditPage); },
      async load() {
        this.loading = true;
        this.error = '';
        try { this.settings = await api(); }
        catch (error) { if (!error.__CANCEL__) this.error = error.message; }
        finally { this.loading = false; }
      },
      async loadAudit(page) {
        if (this.auditLoading) return;
        this.auditLoading = true;
        this.auditError = '';
        try {
          const data = await api('/audit', 'get', {page, limit: this.auditLimit});
          this.auditPage = page;
          this.audit = data.list;
          this.auditTotal = Number(data.total);
        } catch (error) {
          if (!error.__CANCEL__) this.auditError = error.message;
        } finally { this.auditLoading = false; }
      },
      async toggle(enabled) {
        if (this.busy) return;
        this.busy = true;
        try {
          await api('/enabled', 'put', {enabled});
          this.settings.enabled = enabled;
        } catch (error) {
          if (!error.__CANCEL__) this.$message.error(error.message);
        } finally { this.busy = false; }
      },
      edit(row) {
        this.form = row ? {...row, ips: row.ips.join('\n'), tools: [...row.tools], expiry: Date.parse(row.expires_at)} : {
          name: '', admin_id: null, ips: '', tools: [], expiry: Date.now() + 30 * 86400000
        };
        this.formError = '';
        this.editorVisible = true;
      },
      disclose(token) {
        if (!token || this.destroyed) return;
        this.disclosedToken = token;
        this.tokenVisible = true;
      },
      async save() {
        if (this.busy) return;
        const {id, name, admin_id, tools, expiry} = this.form;
        const ips = this.form.ips.split(/[,，\s]+/).filter(Boolean);
        if (!name || !admin_id || !ips.length || !tools.length || !Number.isFinite(expiry) || expiry <= Date.now()) {
          this.formError = '请填写完整授权信息，并设置未来的有效期';
          return;
        }
        this.busy = true;
        this.formError = '';
        try {
          const data = await api(id ? '/tokens/' + id : '/tokens', id ? 'put' : 'post', {
            name, admin_id, ips, tools, expires_at: new Date(expiry).toISOString()
          });
          this.editorVisible = false;
          this.disclose(data?.token);
          await this.load();
        } catch (error) { if (!error.__CANCEL__) this.formError = error.message; }
        finally { this.busy = false; }
      },
      async changeToken(row, action) {
        if (this.busy) return;
        const rotating = action === 'rotate';
        try {
          await this.$confirm(rotating ? '轮换后，原 Token 将立即失效。' : '确认撤销此 Token？',
            rotating ? '轮换 Token' : '撤销 Token', {type: 'warning', confirmButtonText: '确定', cancelButtonText: '取消'});
        } catch { return; }
        if (this.busy || this.destroyed) return;
        this.busy = true;
        try {
          const data = await api('/tokens/' + row.id + (rotating ? '/rotate' : ''), rotating ? 'post' : 'delete');
          this.disclose(data?.token);
          await this.load();
        } catch (error) { if (!error.__CANCEL__) this.$message.error(error.message); }
        finally { this.busy = false; }
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
