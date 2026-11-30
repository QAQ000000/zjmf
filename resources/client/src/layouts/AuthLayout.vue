<script setup lang="ts">
import { computed } from "vue";
import { ArrowLeft, ShieldCheck } from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
withDefaults(
  defineProps<{ title: string; description?: string; compact?: boolean }>(),
  { description: "", compact: false },
);
const auth = useAuthStore();
const site = computed(() => auth.bootstrap?.site);
function safeAsset(input: unknown, fallback = "") {
  return typeof input === "string" &&
    (/^\/(?!\/)/.test(input) || /^https?:\/\//i.test(input))
    ? input
    : fallback;
}
const background = computed(() =>
  safeAsset(
    site.value?.login_background,
    "/themes/clientarea/QRuser/assets_custom/img/new-background.jpg",
  ),
);
</script>
<template>
  <div
    class="auth-layout"
    :style="{ backgroundImage: `url(${JSON.stringify(background)})` }"
  >
    <header class="auth-topbar">
      <RouterLink to="/catalog" class="auth-brand" aria-label="返回商城">
        <img
          v-if="safeAsset(site?.logo)"
          :src="safeAsset(site?.logo)"
          :alt="site?.name || '智简魔方'"
        />
        <span v-else>{{ site?.name || "智简魔方" }}</span>
      </RouterLink>
      <RouterLink to="/catalog" class="ui-button ui-button-quiet"
        ><ArrowLeft :size="16" aria-hidden="true" />返回商城</RouterLink
      >
    </header>
    <main :class="['auth-main', { 'auth-main-compact': compact }]">
      <aside class="auth-illustration" aria-label="服务介绍">
        <img
          :src="'/themes/clientarea/QRuser/assets/images/loginleft.png'"
          alt="云服务与资源管理"
        />
        <div class="auth-promise">
          <ShieldCheck :size="17" aria-hidden="true" /><span>{{
            site?.login_heading || "便捷、安全的云端服务"
          }}</span>
        </div>
        <p v-if="site?.login_description">{{ site.login_description }}</p>
      </aside>
      <section class="auth-card" aria-labelledby="auth-title">
        <div class="auth-heading">
          <h1 id="auth-title">{{ title }}</h1>
          <p v-if="description">{{ description }}</p>
        </div>
        <slot />
      </section>
    </main>
    <footer class="auth-footer">
      {{ site?.name || "智简魔方" }} · 统一用户中心
    </footer>
  </div>
</template>
<style>
.auth-layout {
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  background-position: center;
  background-size: cover;
  background-attachment: fixed;
}
.auth-topbar {
  min-height: var(--topbar-height);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--space-4) var(--space-7);
}
.auth-brand {
  display: inline-flex;
  align-items: center;
  font-size: var(--font-size-title);
  font-weight: var(--font-weight-bold);
  color: var(--color-brand);
  max-width: 50%;
}
.auth-brand img {
  max-height: 36px;
  max-width: 220px;
  object-fit: contain;
}
.auth-main {
  flex: 1;
  width: min(1200px, calc(100% - 64px));
  margin: var(--space-8) auto;
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(340px, 1fr);
  align-items: center;
  gap: var(--space-8);
}
.auth-main-compact {
  grid-template-columns: minmax(0, 1fr) minmax(360px, 1.15fr);
}
.auth-illustration {
  min-width: 0;
  text-align: center;
}
.auth-illustration > img {
  width: 100%;
  object-fit: contain;
}
.auth-illustration > p {
  margin-top: var(--space-2);
  color: var(--color-text-secondary);
}
.auth-promise {
  display: flex;
  gap: var(--space-2);
  justify-content: center;
  align-items: center;
  color: var(--color-text-secondary);
  margin-top: var(--space-4);
}
.auth-card {
  background: var(--color-glass-auth);
  border: 2px solid var(--color-glass-border);
  border-radius: var(--radius-panel);
  -webkit-backdrop-filter: blur(var(--glass-blur));
  backdrop-filter: blur(var(--glass-blur));
  box-shadow: var(--shadow-raised);
  padding: var(--space-7);
  min-width: 0;
}
.auth-heading {
  margin-bottom: var(--space-6);
}
.auth-heading h1 {
  font-size: 24px;
  font-weight: var(--font-weight-medium);
}
.auth-heading p {
  color: var(--color-text-secondary);
  margin-top: var(--space-2);
}
.auth-footer {
  text-align: center;
  padding: var(--space-5);
  font-size: var(--font-size-xs);
  color: var(--color-text-secondary);
}
.auth-form {
  display: grid;
  gap: var(--space-5);
}
.auth-form .ui-input,
.auth-form .ui-select {
  background: var(--color-glass-auth);
  min-height: 46px;
}
.auth-form .ui-button-primary {
  width: 100%;
  min-height: 46px;
  background: var(--brand-gradient);
}
.auth-form .ui-tabs {
  margin-bottom: var(--space-1);
  gap: var(--space-4);
}
.auth-form .ui-tab {
  flex: 1;
  padding-right: 0;
  padding-left: 0;
}
.auth-footer-links {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  justify-content: space-between;
  color: var(--color-text-secondary);
  font-size: var(--font-size-sm);
}
.auth-text-button {
  padding: 0;
  background: none;
  border: 0;
  color: var(--color-brand);
  font: inherit;
}
.auth-code-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: var(--space-2);
}
.auth-code-row .ui-button {
  white-space: nowrap;
}
.auth-phone-row {
  display: grid;
  grid-template-columns: 105px minmax(0, 1fr);
  gap: var(--space-2);
}
.auth-password {
  display: flex;
  position: relative;
}
.auth-password .ui-input {
  padding-right: 48px;
}
.auth-password .ui-icon-button {
  position: absolute;
  right: 3px;
  top: 3px;
}
.auth-secondary {
  padding: var(--space-4);
  background: var(--color-brand-subtle);
  border-radius: var(--radius-control);
  display: grid;
  gap: var(--space-3);
}
@media (max-width: 900px) {
  .auth-main,
  .auth-main-compact {
    width: min(520px, calc(100% - 32px));
    grid-template-columns: minmax(0, 1fr);
    gap: var(--space-6);
    margin-top: var(--space-6);
  }
  .auth-illustration {
    display: none;
  }
  .auth-topbar {
    padding: var(--space-4);
  }
}
@media (max-width: 500px) {
  .auth-card {
    padding: var(--space-6) var(--space-4);
  }
  .auth-heading h1 {
    font-size: var(--font-size-title);
  }
  .auth-topbar .ui-button {
    padding-right: 0;
  }
}
</style>
