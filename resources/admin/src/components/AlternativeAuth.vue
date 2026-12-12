<template>
  <div ref="root" :data-testid="mode === 'manage' ? 'passkey-management' : 'alternative-login'"></div>
</template>
<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  let loading;
  const load = () => loading || (loading = new Promise((resolve, reject) => {
    if (window.ZjmfAlternativeAuth) return resolve();
    const script = document.createElement('script'); script.src = '/alternative-auth.js?v=' + Date.now();
    script.onload = resolve; script.onerror = () => {loading = null; reject(new Error('组件加载失败'));};
    document.head.append(script);
  }));
  exports.default = {
    props: {mode: {type: String, default: 'login'}, captcha: Function, captchaAfter: Function},
    async mounted() {
      try {
        await load(); if (this.disposed) return;
        const api = new URL(typeof window.global === 'string' && window.global || location.pathname, location.href);
        const prefix = api.origin === location.origin ? api.pathname : location.pathname;
        this.widget = window.ZjmfAlternativeAuth.mount(this.$refs.root, {scope: 'admin', mode: this.mode,
          adminPrefix: prefix.replace(/\/$/, ''), captcha: this.captcha, captchaAfter: this.captchaAfter,
          authenticated: response => this.$emit('authenticated', response)});
      } catch (error) {if (!this.disposed) this.$message.error(error.message);}
    },
    beforeDestroy() {this.disposed = true; this.widget?.destroy();},
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
