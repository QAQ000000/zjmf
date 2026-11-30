<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, ref } from "vue";
import { Copy, Eye, EyeOff, KeyRound, RefreshCw, Save } from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
import { errorMessage, request } from "@/api/http";
import FormFeedback from "@/components/FormFeedback.vue";
import ResourceApiPanel from "@/components/ResourceApiPanel.vue";
import SecondVerificationField from "@/components/SecondVerificationField.vue";
const auth = useAuthStore();
const primary = computed(() => auth.bootstrap?.auth.contact_id === 0);
const key = ref("");
const draft = ref("");
const show = ref(false);
const error = ref("");
const success = ref("");
const busy = ref(false);
const revealCode = ref("");
const revealType = ref("email");
const saveCode = ref("");
const saveType = ref("email");
function clearRevealedKey() {
  key.value = "";
  show.value = false;
}
async function run(work: () => Promise<void>) {
  if (busy.value || !primary.value) return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await work();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function reveal() {
  await run(async () => {
    const response = await request<string>("/security/api-key/reveal", {
      method: "POST",
      body: { code: revealCode.value },
    });
    key.value = response.data;
    show.value = true;
    revealCode.value = "";
  });
}
async function generate() {
  await run(async () => {
    const response = await request<{ api_password: string }>(
      "/security/api-key/regenerate",
      { method: "POST" },
    );
    draft.value = response.data.api_password;
    success.value = "已生成新密钥，点击保存后生效";
  });
}
async function save() {
  const candidate=draft.value;
  if (!(await confirmAction({title:"保存主账号 API 密钥",message:"修改密钥后，现有 API 调用需要更新密钥。确认继续？",detail:"保存后旧密钥将失效，请同步更新已配置的 API 调用方。密钥正文不会显示在确认框中。",confirmLabel:"保存密钥",tone:"warning"})))
    return;
  if(candidate!==draft.value||busy.value)return;
  await run(async () => {
    await request("/security/api-key", {
      method: "PUT",
      body: { api_password: draft.value, code: saveCode.value },
    });
    key.value = "";
    show.value = false;
    draft.value = "";
    saveCode.value = "";
    success.value = "API 密钥已更新";
  });
}
async function copy() {
  await run(async () => {
    await navigator.clipboard.writeText(key.value);
    success.value = "密钥已复制";
  });
}
onBeforeUnmount(() => {
  key.value = "";
  draft.value = "";
  revealCode.value = "";
  saveCode.value = "";
});
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>API 管理</h1>
        <p>主账号 API 凭据与访问安全</p>
      </div>
      <RouterLink to="/logs?type=api" class="ui-button"
        >API 请求日志</RouterLink
      >
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <p v-if="!primary" class="ui-feedback ui-feedback-error" role="alert">
      子账号无权读取或修改主账号 API 密钥。
    </p>
    <template v-else
      ><section class="ui-card">
        <h2 class="ui-section-heading">
          <KeyRound :size="18" aria-hidden="true" />当前 API 密钥
        </h2>
        <p class="ui-description">密钥仅在您主动查看时读取，请勿透露给他人。</p>
        <form class="ui-form api-form" @submit.prevent="reveal">
          <SecondVerificationField
            v-model="revealCode"
            v-model:type="revealType"
            action="get_api_pwd"
          />
          <div class="ui-actions">
            <button class="ui-button" :disabled="busy" type="submit">
              <Eye :size="16" aria-hidden="true" />验证并查看密钥
            </button>
          </div>
          <div v-if="key" class="ui-row">
            <input
              class="ui-input api-key"
              :value="key"
              :type="show ? 'text' : 'password'"
              readonly
              aria-label="当前 API 密钥"
              autocomplete="off"
            /><button
              class="ui-icon-button"
              type="button"
              :aria-label="show ? '隐藏密钥' : '显示密钥'"
              @click="show = !show"
            >
              <component
                :is="show ? EyeOff : Eye"
                :size="18"
                aria-hidden="true"
              /></button
            ><button
              class="ui-icon-button"
              type="button"
              aria-label="复制密钥"
              @click="copy"
            >
              <Copy :size="18" aria-hidden="true" />
            </button>
          </div>
        </form>
      </section>
      <section class="ui-card">
        <h2>修改 API 密钥</h2>
        <form class="ui-form api-form" @submit.prevent="save">
          <div class="ui-field">
            <label for="api-draft">新密钥</label
            ><input
              id="api-draft"
              v-model="draft"
              type="password"
              class="ui-input"
              autocomplete="new-password"
              required
              minlength="8"
              maxlength="32"
            /><small>8–32 位，包含大小写字母、数字和特殊字符。</small>
          </div>
          <div class="ui-actions">
            <button
              class="ui-button"
              :disabled="busy"
              type="button"
              @click="generate"
            >
              <RefreshCw :size="16" aria-hidden="true" />随机生成
            </button>
          </div>
          <SecondVerificationField
            v-model="saveCode"
            v-model:type="saveType"
            action="modify_api_pwd"
          />
          <div class="ui-actions">
            <button
              class="ui-button ui-button-primary"
              :disabled="busy || !draft"
              type="submit"
            >
              <Save :size="17" aria-hidden="true" />保存新密钥
            </button>
          </div>
        </form>
      </section>
      <ResourceApiPanel @reset="clearRevealedKey"
    /></template>
  </div>
</template>
<style scoped>
.api-form {
  max-width: 660px;
  margin-top: var(--space-5);
}
.api-key {
  flex: 1;
  min-width: 180px;
  font-family: monospace;
}
</style>
