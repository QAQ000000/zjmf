<template>
  <el-card shadow="never" data-testid="bot-template-editor" style="margin:16px 0">
    <div slot="header">机器人通知</div>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <div v-loading="loading">
      <el-switch v-model="enabled" active-text="启用" :disabled="busy" />
      <el-input v-model="message" type="textarea" :rows="6" maxlength="60000" placeholder="留空使用默认正文" style="margin:12px 0" />
      <div style="margin-bottom:12px">
        <el-button v-for="item in variables" :key="item.variable" size="mini" @click="insert(item.variable)">{{ item.name }}</el-button>
      </div>
      <el-button size="small" type="primary" :loading="busy" @click="save">保存机器人设置</el-button>
      <el-button size="small" :disabled="busy" @click="restore">恢复默认</el-button>
      <el-button size="small" :disabled="busy" @click="preview">预览</el-button>
      <pre v-if="previewText" style="white-space:pre-wrap;overflow-wrap:anywhere;margin:12px 0 0">{{ previewText }}</pre>
    </div>
  </el-card>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const api = requireModule('bot-api').request;
  exports.default = {
    props: {templateId: {type: [Number, String], required: true}},
    data() { return {message: '', enabled: true, variables: [], previewText: '', loading: false, busy: false, error: '', requestId: 0}; },
    created() { this.load(); },
    beforeDestroy() { this.requestId++; },
    watch: {templateId() { this.load(); }},
    methods: {
      async load() {
        const id = ++this.requestId; this.loading = true; this.error = '';
        try {
          const data = await api('bots/templates/' + this.templateId);
          if (id !== this.requestId) return;
          this.message = data.bot_message || ''; this.enabled = !Boolean(Number(data.bot_disabled));
          this.variables = data.variables || []; this.previewText = '';
        } catch (error) { if (id === this.requestId && !error.__CANCEL__) this.error = error.message; }
        finally { if (id === this.requestId) this.loading = false; }
      },
      insert(variable) { this.message += variable; this.previewText = ''; },
      async execute(callback) {
        if (this.busy || this.loading) return;
        this.busy = true; this.error = '';
        try { await callback(); }
        catch (error) { if (!error.__CANCEL__) this.error = error.message; }
        finally { this.busy = false; }
      },
      async save() {
        await this.execute(async () => {
          await api('bots/templates/' + this.templateId, 'put', {bot_message: this.message, bot_disabled: this.enabled ? 0 : 1});
          this.$message.success('机器人设置已保存');
        });
      },
      async restore() {
        await this.execute(async () => {
          await api('bots/templates/' + this.templateId, 'put', {bot_message: '', bot_disabled: this.enabled ? 0 : 1});
          this.message = ''; this.previewText = ''; this.$message.success('已恢复默认正文');
        });
      },
      async preview() {
        await this.execute(async () => {
          const data = await api('bots/templates/' + this.templateId + '/preview', 'post', {bot_message: this.message});
          this.previewText = data.text;
        });
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
