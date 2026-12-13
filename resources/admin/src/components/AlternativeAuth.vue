<template>
  <section>
    <div ref="root" data-testid="passkey-management" hidden></div>
    <div v-if="providers.length" style="max-width:640px;margin-top:20px" data-testid="oauth-management">
      <h3>第三方登录</h3>
      <el-input v-model="password" type="password" show-password placeholder="当前密码" label="当前密码" autocomplete="current-password" :disabled="busy" />
      <div v-for="provider in providers" :key="provider.provider" style="display:flex;align-items:center;gap:12px;margin-top:8px">
        <span>{{ provider.label }}</span>
        <el-button v-if="provider.bound" size="small" :disabled="busy" @click="updateProvider(provider)">解绑</el-button>
        <el-button v-else size="small" :disabled="busy" @click="updateProvider(provider)">绑定</el-button>
      </div>
    </div>
  </section>
</template>
<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  let loading;
  const loadAuth = () => {
    if (window.ZjmfAlternativeAuth) return Promise.resolve(window.ZjmfAlternativeAuth);
    return loading || (loading = new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = '/alternative-auth.js?v=' + Date.now();
      script.onload = () => resolve(window.ZjmfAlternativeAuth);
      script.onerror = () => { loading = null; reject(new Error('组件加载失败')); };
      document.head.append(script);
    }));
  };
  const adminPrefix = () => {
    const api = new URL(typeof window.global === 'string' && window.global || location.pathname, location.href);
    const prefix = api.origin === location.origin ? api.pathname : location.pathname;
    return prefix.replace(/\/$/, '');
  };
  exports.loadAuth = loadAuth;
  exports.adminPrefix = adminPrefix;
  exports.default = {
    data() { return {providers: [], password: '', busy: false}; },
    async mounted() {
      const url = new URL(location.href);
      const status = url.searchParams.get('oauth_status');
      if (status) {
        url.searchParams.delete('oauth_status');
        history.replaceState(history.state, '', url);
        if (status === 'bound') this.$message.success('绑定成功');
        if (status === 'error') this.$message.error('绑定失败');
      }
      try {
        const auth = await loadAuth();
        if (this.disposed) return;
        this.widget = auth.mount(this.$refs.root, {scope: 'admin', mode: 'manage', adminPrefix: adminPrefix()});
        await this.loadProviders();
      } catch (error) { if (!this.disposed) this.$message.error(error.message); }
    },
    methods: {
      async loadProviders() {
        const auth = await loadAuth();
        const {data} = await auth.request(adminPrefix() + '/me/oauth');
        if (!this.disposed) this.providers = data;
      },
      async updateProvider(provider) {
        if (this.busy) return;
        if (!this.password) return this.$message.error('请输入当前密码');
        this.busy = true;
        try {
          if (provider.bound && !window.confirm('解绑 ' + provider.label + '？')) return;
          const auth = await loadAuth();
          const path = adminPrefix() + '/me/oauth/' + encodeURIComponent(provider.provider);
          const {data} = await auth.request(path, provider.bound ? 'DELETE' : 'POST', {password: this.password});
          this.password = '';
          if (!provider.bound) return location.assign(data.url);
          this.$message.success('解绑成功');
          await this.loadProviders();
        } catch (error) { this.$message.error(error.message); }
        finally { this.busy = false; }
      },
    },
    beforeDestroy() { this.disposed = true; this.widget?.destroy(); },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0,
  };
}
</script>
