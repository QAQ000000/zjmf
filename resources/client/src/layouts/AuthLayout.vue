<script setup lang="ts">
import { computed } from "vue";
import { ArrowLeft } from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
const props = withDefaults(
  defineProps<{
    title: string;
    description?: string;
    compact?: boolean;
    variant?: "login" | "register" | "reset" | "panel";
  }>(),
  { description: "", compact: false, variant: "panel" },
);
const auth = useAuthStore();
const site = computed(() => auth.bootstrap?.site);
const split = computed(() => props.variant === "login");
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
    :class="['auth-layout', `auth-layout--${variant}`]"
    :data-auth-page="variant"
    :data-auth-layout="split ? 'split' : 'single'"
    data-reference-theme="QRuser"
    :style="{ backgroundImage: `url(${JSON.stringify(background)})` }"
  >
    <header class="auth-topbar" data-legacy-region="page-topbar">
      <RouterLink to="/catalog" class="auth-brand" aria-label="返回商城">
        <img
          v-if="safeAsset(site?.logo)"
          :src="safeAsset(site?.logo)"
          :alt="site?.name || '智简魔方'"
        />
        <span v-else>{{ site?.name || "智简魔方" }}</span>
      </RouterLink>
      <RouterLink to="/catalog" class="auth-return"
        ><ArrowLeft :size="16" aria-hidden="true" />返回商城</RouterLink
      >
    </header>
    <main
      :class="['auth-main', split ? 'auth-main--split' : 'auth-main--single']"
      :data-legacy-region="split ? 'widthLimit.zdlogin' : 'login_right'"
    >
      <aside
        v-if="split"
        class="auth-illustration"
        aria-label="服务介绍"
        data-legacy-region="loginAdv"
      >
        <img
          :src="'/themes/clientarea/QRuser/assets/images/loginleft.png'"
          alt="云服务与资源管理"
        />
      </aside>
      <section
        class="auth-card"
        aria-labelledby="auth-title"
        :data-legacy-region="split ? 'loginDiv' : 'auth-full-page-content'"
      >
        <h1 v-if="split" id="auth-title" class="sr-only">{{ title }}</h1>
        <header v-else class="auth-heading" data-legacy-region="item">
          <h1 id="auth-title">
            {{ variant === "panel" ? title : `${site?.name || ""}${title}` }}
          </h1>
          <p v-if="variant === 'panel' && description">{{ description }}</p>
        </header>
        <div
          v-if="$slots.tabs"
          class="auth-tabs"
          data-legacy-region="QRLoginSwitchDiv"
        >
          <slot name="tabs" />
        </div>
        <div
          class="auth-body"
          :data-legacy-region="
            split ? 'hwLoginDivId' : variant === 'reset' ? 'qregb' : 'qrebg'
          "
        >
          <slot />
        </div>
      </section>
    </main>
  </div>
</template>
<style>
.auth-layout {
  min-height: 100dvh;
  position: relative;
  overflow-x: clip;
  background-position: left top;
  background-size: cover;
  background-attachment: fixed;
}
.auth-topbar {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  min-height: var(--topbar-height);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 var(--space-6);
  background: var(--color-glass-topbar);
  -webkit-backdrop-filter: blur(var(--glass-blur));
  backdrop-filter: blur(var(--glass-blur));
}
.auth-brand {
  display: inline-flex;
  align-items: center;
  font-size: var(--font-size-section);
  font-weight: var(--font-weight-medium);
  color: var(--color-text);
  max-width: 50%;
}
.auth-brand img {
  max-height: 32px;
  max-width: 220px;
  object-fit: contain;
}
.auth-return {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--color-text-secondary);
  font-size: var(--font-size-sm);
}
.auth-main--split {
  position: absolute;
  top: 45dvh;
  left: 50%;
  transform: translate(-50%, -50%);
  display: flex;
  align-items: flex-start;
  width: min(1176px, calc(100% - 48px));
}
.auth-illustration {
  flex: 1 1 800px;
  width: 800px;
  height: 438px;
  min-width: 0;
}
.auth-illustration img {
  width: 100%;
  height: auto;
  object-fit: contain;
}
.auth-card {
  background: var(--color-glass-auth);
  border: 0;
  -webkit-backdrop-filter: blur(var(--glass-blur));
  backdrop-filter: blur(var(--glass-blur));
  min-width: 0;
}
.auth-main--split .auth-card {
  flex: 0 0 376px;
  width: 376px;
  min-height: 438px;
  border-radius: var(--radius-panel);
  background: var(--color-glass-login);
  box-shadow: none;
}
.auth-main--split .auth-card:hover,
.auth-main--split .auth-card:focus-within {
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}
.auth-main--split .auth-body {
  padding: 44px;
}
.auth-main--single {
  width: calc((100% - 24px) / 2);
  margin: 68px auto;
}
.auth-main--single .auth-card {
  border-radius: 0;
  box-shadow: 0 5px 15px 0 var(--color-shadow);
}
.auth-main--single .auth-body {
  padding: 30px;
}
.auth-heading {
  border-bottom: 1px solid var(--color-border);
  padding: 0 50px;
  background: var(--color-glass-auth);
}
.auth-heading h1 {
  font-size: 18px;
  line-height: 68px;
  font-weight: var(--font-weight-normal);
}
.auth-heading p {
  margin: 0 0 var(--space-4);
  color: var(--color-text-secondary);
}
.auth-form {
  display: grid;
  gap: var(--space-5);
}
.auth-form .ui-input,
.auth-form .ui-select {
  background: transparent;
  min-height: 46px;
  border-radius: var(--radius-sm);
}
.auth-layout--login .auth-form {
  gap: var(--space-6);
}
.auth-layout--login .ui-input,
.auth-layout--login .ui-select {
  height: 48px;
  padding-right: var(--space-4);
  padding-left: var(--space-4);
}
.auth-layout--reset .ui-input,
.auth-layout--reset .ui-select,
.auth-layout--reset .auth-code-row .ui-button {
  min-height: 53px;
}
.auth-form .ui-button-primary {
  width: 100%;
  min-height: 46px;
  border-radius: var(--radius-sm);
  background: var(--brand-gradient);
}
.auth-layout--login .ui-button-primary {
  min-height: 44px;
  height: 44px;
  font-size: 16px;
}
.auth-layout--reset .ui-button-primary {
  min-height: 53px;
}
.auth-tabs .ui-tabs {
  gap: 0;
  border-bottom: 0;
  overflow: visible;
  height: 65px;
}
.auth-tabs .ui-tab {
  height: 100%;
  flex: 1;
  padding: 0;
  font-size: 18px;
  border: 0;
  position: relative;
  color: var(--color-text-secondary);
}
.auth-tabs .ui-tab[aria-selected="true"] {
  color: var(--color-text-strong);
}
.auth-tabs .ui-tab[aria-selected="true"]::after {
  content: "";
  position: absolute;
  bottom: 3px;
  left: 50%;
  transform: translateX(-50%);
  width: 4em;
  max-width: 100%;
  height: 3px;
  background: currentColor;
}
.auth-main--single .auth-form > .ui-tabs {
  margin-bottom: var(--space-1);
  gap: var(--space-4);
}
.auth-main--single .auth-form > .ui-tabs .ui-tab {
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
  font-size: 14px;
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
  padding-right: var(--space-3);
  padding-left: var(--space-3);
}
.auth-phone-row {
  display: grid;
  grid-template-columns: 100px minmax(0, 1fr);
  gap: 0;
}
.auth-phone-row .ui-select {
  border-top-right-radius: 0;
  border-bottom-right-radius: 0;
}
.auth-phone-row .ui-input {
  border-left: 0;
  border-top-left-radius: 0;
  border-bottom-left-radius: 0;
}
.auth-password {
  display: flex;
  position: relative;
}
.auth-password .ui-input {
  padding-right: 42px;
}
.auth-password .ui-icon-button {
  position: absolute;
  right: 3px;
  top: 3px;
}
.auth-secondary {
  display: grid;
  gap: var(--space-3);
}
@media (max-width: 768px) {
  .auth-topbar {
    padding: 0 var(--space-4);
  }
  .auth-main--split {
    position: static;
    transform: none;
    width: 100%;
    max-width: 500px;
    margin: var(--space-6) auto 0;
  }
  .auth-illustration {
    height: 45px;
  }
  .auth-tabs .ui-tabs {
    height: 45px;
  }
  .auth-tabs .ui-tab {
    font-size: 14px;
  }
  .auth-main--single {
    width: 93%;
    margin: 15vw auto;
  }
  .auth-layout--reset .ui-input,
  .auth-layout--reset .ui-select,
  .auth-layout--reset .ui-button-primary,
  .auth-layout--reset .auth-code-row .ui-button {
    min-height: 46px;
  }
}
@media (max-width: 500px) {
  .auth-layout--login {
    display: flex;
    flex-direction: column;
    justify-content: center;
  }
  .auth-layout--login .auth-topbar {
    display: none;
  }
  .auth-main--split {
    margin-top: 0;
  }
  .auth-illustration {
    display: none;
  }
  .auth-main--split .auth-card {
    flex-basis: 100%;
    width: 100%;
    min-height: 0;
    border-radius: 0;
    box-shadow: none;
  }
  .auth-main--split .auth-body {
    padding: 40px 15px;
  }
  .auth-layout--login .ui-input {
    border-top: 0;
    border-left: 0;
    border-right: 0;
    border-radius: 0;
    padding-left: 2px;
    box-shadow: none;
  }
  .auth-layout--login .auth-phone-row .ui-select {
    border-top: 0;
    border-left: 0;
    border-right: 0;
    border-radius: 0;
    box-shadow: none;
  }
  .auth-main--single .auth-heading {
    padding: 0 30px;
  }
}
@media (min-width: 769px) and (max-height: 760px) {
  .auth-main--split {
    position: relative;
    top: auto;
    left: auto;
    transform: none;
    margin: calc(var(--topbar-height) + var(--space-6)) auto var(--space-6);
  }
}
</style>
