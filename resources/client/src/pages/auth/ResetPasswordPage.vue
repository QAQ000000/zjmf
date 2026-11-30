<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { KeyRound } from "@lucide/vue";
import AuthLayout from "@/layouts/AuthLayout.vue";
import CaptchaField from "@/components/CaptchaField.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import { errorMessage, request } from "@/api/http";
import {
  useAuthOptions,
  useVerificationCode,
} from "@/composables/useAuthOptions";
const {
  options,
  loading,
  error: optionError,
  reload,
} = useAuthOptions("pwreset");
const mode = ref("");
const account = ref("");
const phoneCode = ref("86");
const password = ref("");
const confirmPassword = ref("");
const code = ref("");
const captcha = ref("");
const idtoken = ref("");
const busy = ref(false);
const error = ref("");
const success = ref("");
const verification = useVerificationCode();
const captchaRef = ref<InstanceType<typeof CaptchaField> | null>(null);
const modes = computed(() => [
  ...(options.value.pwreset_phone ? [{ id: "phone", label: "手机找回" }] : []),
  ...(options.value.pwreset_email ? [{ id: "email", label: "邮箱找回" }] : []),
]);
watch(
  modes,
  (value) => {
    if (!value.some((item) => item.id === mode.value))
      mode.value = value[0]?.id ?? "";
  },
  { immediate: true },
);
watch(mode, () => {
  account.value = "";
  error.value = "";
  captcha.value = "";
  idtoken.value = "";
});
const needsCaptcha = computed(
  () =>
    Number(
      mode.value === "phone"
        ? options.value.pwreset_phone?.captcha
        : options.value.pwreset_email?.captcha,
    ) === 1,
);
async function submit() {
  if (busy.value || !mode.value) return;
  if (password.value !== confirmPassword.value) {
    error.value = "两次输入的密码不一致";
    return;
  }
  busy.value = true;
  error.value = "";
  try {
    await request("/pwreset", {
      method: "POST",
      body: {
        [mode.value]: {
          [mode.value]: account.value.trim(),
          phone_code: phoneCode.value.replace(/^\+/, ""),
          password: password.value,
          code: code.value,
          captcha: captcha.value,
          idtoken: idtoken.value,
        },
      },
    });
    success.value = "密码重置成功，请使用新密码登录。";
    password.value = "";
    confirmPassword.value = "";
    code.value = "";
  } catch (failure) {
    error.value = errorMessage(failure);
    if (needsCaptcha.value) await captchaRef.value?.refresh();
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <AuthLayout
    title="找回密码"
    description="验证已绑定的邮箱或手机，设置新的登录密码"
    compact
  >
    <div v-if="loading" class="ui-loading">
      <span class="ui-spinner" />加载找回方式
    </div>
    <div v-else-if="optionError" class="ui-stack">
      <FormFeedback :message="optionError" /><button
        class="ui-button"
        @click="reload"
      >
        重新加载
      </button>
    </div>
    <div v-else-if="success" class="ui-stack">
      <FormFeedback :message="success" tone="success" /><RouterLink
        :to="{ name: 'login' }"
        class="ui-button ui-button-primary"
        >返回登录</RouterLink
      >
    </div>
    <p v-else-if="!modes.length" class="ui-feedback ui-feedback-info">
      当前站点暂未开放密码找回，请联系管理员。
    </p>
    <form v-else class="auth-form" @submit.prevent="submit">
      <FormFeedback :message="error" />
      <div class="ui-tabs" role="tablist" aria-label="找回方式">
        <button
          v-for="item in modes"
          :key="item.id"
          class="ui-tab"
          type="button"
          role="tab"
          :aria-selected="mode === item.id"
          @click="mode = item.id"
        >
          {{ item.label }}
        </button>
      </div>
      <div class="ui-field">
        <label for="reset-account">{{
          mode === "phone" ? "手机号码" : "邮箱"
        }}</label>
        <div :class="{ 'auth-phone-row': mode === 'phone' }">
          <select
            v-if="mode === 'phone'"
            v-model="phoneCode"
            class="ui-select"
            aria-label="手机区号"
          >
            <option v-if="!options.sms_country?.length" value="86">+86</option>
            <option
              v-for="country in options.sms_country"
              :key="country.phone_code"
              :value="country.phone_code"
            >
              {{ country.link || country.phone_code }}
            </option></select
          ><input
            id="reset-account"
            v-model="account"
            class="ui-input"
            :type="mode === 'phone' ? 'tel' : 'email'"
            :autocomplete="mode === 'phone' ? 'tel-national' : 'email'"
            required
            :maxlength="mode === 'phone' ? 15 : 254"
            :placeholder="
              mode === 'phone' ? '请输入手机号码' : '请输入邮箱地址'
            "
          />
        </div>
      </div>
      <CaptchaField
        v-if="needsCaptcha"
        :key="mode"
        ref="captchaRef"
        v-model="captcha"
        @token="idtoken = $event"
      />
      <div class="ui-field">
        <label for="reset-code">验证码</label>
        <div class="auth-code-row">
          <input
            id="reset-code"
            v-model="code"
            class="ui-input"
            required
            autocomplete="one-time-code"
            inputmode="numeric"
            maxlength="12"
            placeholder="请输入验证码"
          /><button
            class="ui-button"
            type="button"
            :disabled="
              verification.sending.value || verification.cooldown.value > 0
            "
            @click="
              verification.send(
                `pwreset_${mode}`,
                mode,
                account,
                phoneCode,
                captcha,
                idtoken,
              )
            "
          >
            {{
              verification.cooldown.value
                ? `${verification.cooldown.value}s 后重试`
                : "获取验证码"
            }}
          </button>
        </div>
      </div>
      <FormFeedback :message="verification.error.value" /><FormFeedback
        :message="verification.sent.value"
        tone="success"
      />
      <div class="ui-field">
        <label for="reset-password">新密码</label
        ><input
          id="reset-password"
          v-model="password"
          type="password"
          class="ui-input"
          autocomplete="new-password"
          required
          minlength="6"
          maxlength="32"
          placeholder="请输入 6–32 位新密码"
        />
      </div>
      <div class="ui-field">
        <label for="reset-confirm">确认新密码</label
        ><input
          id="reset-confirm"
          v-model="confirmPassword"
          type="password"
          class="ui-input"
          autocomplete="new-password"
          required
          minlength="6"
          maxlength="32"
          placeholder="请再次输入新密码"
        />
      </div>
      <button
        class="ui-button ui-button-primary"
        type="submit"
        :disabled="busy"
      >
        <span v-if="busy" class="ui-spinner" /><KeyRound
          v-else
          :size="17"
          aria-hidden="true"
        />{{ busy ? "正在提交…" : "重置密码" }}
      </button>
      <div class="auth-footer-links">
        <RouterLink :to="{ name: 'login' }">返回登录</RouterLink
        ><RouterLink :to="{ name: 'register' }">注册新账号</RouterLink>
      </div>
    </form>
  </AuthLayout>
</template>
