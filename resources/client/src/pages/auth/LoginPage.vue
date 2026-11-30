<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Eye, EyeOff } from "@lucide/vue";
import AuthLayout from "@/layouts/AuthLayout.vue";
import CaptchaField from "@/components/CaptchaField.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import { ApiError, errorMessage, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import {
  useAuthOptions,
  useVerificationCode,
} from "@/composables/useAuthOptions";
import { safeReturn, safeUrl } from "@/utils/format";
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const {
  options,
  loading,
  error: optionError,
  reload,
} = useAuthOptions("login");
const mode = ref("");
const account = ref("");
const phone = ref("");
const phoneCode = ref("86");
const password = ref("");
const code = ref("");
const captcha = ref("");
const idtoken = ref("");
const showPassword = ref(false);
const busy = ref(false);
const error = ref("");
const captchaRef = ref<InstanceType<typeof CaptchaField> | null>(null);
const verification = useVerificationCode();
const secondary = useVerificationCode();
const secondaryCode = ref("");
const secondaryAccount = ref("");
const secondaryType = ref("email");
const challenge = ref<{ name: string; account?: string; name_zh?: string }[]>(
  [],
);
const modes = computed(() => [
  ...(options.value.login_phone
    ? [{ id: "phone", label: "手机密码登录" }]
    : []),
  ...(options.value.login_email || options.value.login_id
    ? [
        {
          id: "account",
          label:
            options.value.login_email && options.value.login_id
              ? "邮箱 / ID 登录"
              : options.value.login_email
                ? "邮箱登录"
                : "ID 登录",
        },
      ]
    : []),
  ...(options.value.login_phone_captcha
    ? [{ id: "phone_code", label: "短信登录" }]
    : []),
]);
const primaryModes = computed(() =>
  modes.value.filter(
    (item) =>
      item.id !== "phone_code" ||
      !modes.value.some((mode) => mode.id === "phone"),
  ),
);
watch(
  modes,
  (value) => {
    if (!value.some((item) => item.id === mode.value))
      mode.value = value[0]?.id ?? "";
  },
  { immediate: true },
);
watch(mode, () => {
  error.value = "";
  captcha.value = "";
  idtoken.value = "";
  challenge.value = [];
});
const accountKey = computed(() =>
  options.value.login_id && /^\d+$/.test(account.value.trim()) ? "id" : "email",
);
const needsCaptcha = computed(
  () =>
    Number(
      mode.value === "phone"
        ? options.value.login_phone?.captcha
        : mode.value === "phone_code"
          ? options.value.login_phone_captcha?.captcha
          : accountKey.value === "id"
            ? options.value.login_id?.captcha
            : options.value.login_email?.captcha,
    ) === 1,
);
const currentChallenge = computed(() =>
  challenge.value.find((item) => item.name === secondaryType.value),
);
async function beginOauth(provider: string) {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    const result = await request<{ url: string }>(
      `/oauth/${encodeURIComponent(provider)}/authorize`,
      { method: "POST" },
    );
    const target = safeUrl(result.data.url);
    if (!target) throw new Error("授权地址无效");
    window.location.assign(target);
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
function resetSecondary() {
  secondaryAccount.value = "";
  secondaryCode.value = "";
}
function loginPayload(): Record<string, unknown> {
  const fields = {
    password: password.value,
    captcha: captcha.value,
    idtoken: idtoken.value,
  };
  if (mode.value === "account")
    return {
      [accountKey.value]: {
        ...fields,
        [accountKey.value]: account.value.trim(),
      },
    };
  return {
    [mode.value]: {
      ...fields,
      phone: phone.value.trim(),
      phone_code: phoneCode.value.replace(/^\+/, ""),
      code: code.value,
    },
  };
}
function readChallenge(failure: unknown): boolean {
  const message = failure instanceof ApiError ? failure.payload.msg : null;
  if (
    !message ||
    typeof message !== "object" ||
    !("second_verify" in message) ||
    !Array.isArray(message.second_verify)
  )
    return false;
  challenge.value = message.second_verify.filter(
    (
      item: unknown,
    ): item is { name: string; account?: string; name_zh?: string } =>
      Boolean(
        item &&
        typeof item === "object" &&
        "name" in item &&
        ["email", "phone"].includes(String(item.name)),
      ),
  );
  if (!challenge.value.length) return false;
  secondaryType.value = challenge.value[0]!.name;
  secondaryAccount.value =
    secondaryType.value === "phone" && mode.value !== "account"
      ? phone.value
      : secondaryType.value === "email" && accountKey.value === "email"
        ? account.value
        : "";
  return true;
}
async function submit() {
  if (busy.value || !mode.value) return;
  busy.value = true;
  error.value = "";
  try {
    await auth.login(loginPayload());
    password.value = "";
    await router.replace(safeReturn(route.query.redirect));
  } catch (failure) {
    if (!readChallenge(failure)) {
      error.value = errorMessage(failure);
      if (needsCaptcha.value) await captchaRef.value?.refresh();
    }
  } finally {
    busy.value = false;
  }
}
async function verifySecondary() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/second_verify", {
      method: "POST",
      body: {
        account: secondaryAccount.value.trim(),
        code: secondaryCode.value,
      },
    });
    challenge.value = [];
  } catch (failure) {
    error.value = errorMessage(failure);
    return;
  } finally {
    busy.value = false;
  }
  await submit();
}
</script>
<template>
  <AuthLayout title="登录" variant="login">
    <template
      v-if="!loading && !optionError && modes.length && !challenge.length"
      #tabs
    >
      <div class="ui-tabs" role="tablist" aria-label="登录方式">
        <button
          v-for="item in primaryModes"
          :key="item.id"
          class="ui-tab"
          type="button"
          role="tab"
          :aria-selected="
            mode === item.id || (mode === 'phone_code' && item.id === 'phone')
          "
          @click="mode = item.id"
        >
          {{
            item.id === "phone" || item.id === "phone_code"
              ? "手机登录"
              : item.label
          }}
        </button>
      </div>
    </template>
    <div v-if="loading" class="ui-loading">
      <span class="ui-spinner" />加载登录方式
    </div>
    <div v-else-if="optionError" class="ui-stack">
      <FormFeedback :message="optionError" /><button
        class="ui-button"
        @click="reload"
      >
        重新加载
      </button>
    </div>
    <p v-else-if="!modes.length" class="ui-feedback ui-feedback-info">
      当前站点暂未开放登录，请联系管理员。
    </p>
    <form
      v-else
      class="auth-form"
      @submit.prevent="challenge.length ? verifySecondary() : submit()"
    >
      <FormFeedback :message="error" />
      <template v-if="!challenge.length">
        <div v-if="mode === 'account'" class="ui-field">
          <label class="sr-only" for="login-account">{{
            options.login_email && options.login_id
              ? "邮箱 / ID"
              : options.login_email
                ? "邮箱"
                : "ID"
          }}</label
          ><input
            id="login-account"
            v-model="account"
            class="ui-input"
            autocomplete="username"
            required
            maxlength="254"
            placeholder="请输入您的账号"
          />
        </div>
        <div v-else class="ui-field">
          <label class="sr-only" for="login-phone">手机号码</label>
          <div class="auth-phone-row">
            <select v-model="phoneCode" class="ui-select" aria-label="手机区号">
              <option v-if="!options.sms_country?.length" value="86">
                +86
              </option>
              <option
                v-for="country in options.sms_country"
                :key="country.phone_code"
                :value="String(country.phone_code).replace(/^\+/, '')"
              >
                {{ country.link || country.phone_code }}
              </option></select
            ><input
              id="login-phone"
              v-model="phone"
              class="ui-input"
              autocomplete="tel-national"
              inputmode="tel"
              required
              minlength="4"
              maxlength="15"
              placeholder="请输入手机号码"
            />
          </div>
        </div>
        <div v-if="mode !== 'phone_code'" class="ui-field">
          <label class="sr-only" for="login-password">密码</label>
          <div class="auth-password">
            <input
              id="login-password"
              v-model="password"
              class="ui-input"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              required
              minlength="6"
              maxlength="32"
              placeholder="请输入登录密码"
            /><button
              class="ui-icon-button"
              type="button"
              :aria-label="showPassword ? '隐藏密码' : '显示密码'"
              @click="showPassword = !showPassword"
            >
              <component
                :is="showPassword ? EyeOff : Eye"
                :size="18"
                aria-hidden="true"
              />
            </button>
          </div>
        </div>
        <CaptchaField
          v-if="needsCaptcha"
          :key="`${mode}-${accountKey}`"
          ref="captchaRef"
          v-model="captcha"
          @token="idtoken = $event"
        />
        <template v-if="mode === 'phone_code'">
          <div class="ui-field">
            <label class="sr-only" for="login-code">短信验证码</label>
            <div class="auth-code-row">
              <input
                id="login-code"
                v-model="code"
                class="ui-input"
                inputmode="numeric"
                autocomplete="one-time-code"
                required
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
                    'login_phone_code',
                    'phone',
                    phone,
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
        </template>
        <button
          class="ui-button ui-button-primary"
          type="submit"
          :disabled="busy"
        >
          <span v-if="busy" class="ui-spinner" />{{
            busy ? "正在登录…" : "登录"
          }}
        </button>
        <div class="auth-footer-links">
          <RouterLink
            :to="{
              name: 'register',
              query: route.query.redirect
                ? { redirect: route.query.redirect }
                : {},
            }"
            >立即注册</RouterLink
          >
          <RouterLink :to="{ name: 'password-reset' }">忘记密码？</RouterLink>
          <button
            v-if="
              mode !== 'account' &&
              modes.some((item) => item.id === 'phone_code') &&
              modes.some((item) => item.id === 'phone')
            "
            class="auth-text-button"
            type="button"
            data-auth-action="toggle-phone-method"
            @click="mode = mode === 'phone_code' ? 'phone' : 'phone_code'"
          >
            {{ mode === "phone_code" ? "密码登录 》" : "验证码登录 》" }}
          </button>
        </div>
        <div v-if="options.Oauth?.length" class="ui-stack">
          <div class="ui-divider" />
          <p class="ui-muted">其他登录方式</p>
          <div class="ui-row">
            <button
              v-for="provider in options.Oauth"
              :key="provider.dirName"
              class="ui-button ui-button-small"
              type="button"
              :disabled="busy || provider.available === false"
              @click="beginOauth(provider.dirName)"
            >
              {{ provider.name }}
            </button>
          </div>
        </div>
      </template>
      <section v-else class="auth-secondary" aria-label="登录二次验证">
        <h2>安全验证</h2>
        <p class="ui-muted">请验证已绑定的邮箱或手机后继续登录。</p>
        <div class="ui-field">
          <label for="second-type">验证方式</label
          ><select
            id="second-type"
            v-model="secondaryType"
            class="ui-select"
            @change="resetSecondary"
          >
            <option
              v-for="item in challenge"
              :key="item.name"
              :value="item.name"
            >
              {{ item.name_zh || (item.name === "email" ? "邮箱" : "手机") }}
              {{ item.account }}
            </option>
          </select>
        </div>
        <div class="ui-field">
          <label for="second-account"
            >请输入绑定的{{
              secondaryType === "email" ? "邮箱" : "手机号码"
            }}</label
          ><input
            id="second-account"
            v-model="secondaryAccount"
            class="ui-input"
            :type="secondaryType === 'email' ? 'email' : 'tel'"
            :placeholder="currentChallenge?.account || ''"
            required
            autocomplete="off"
          />
        </div>
        <div class="ui-field">
          <label for="second-code">验证码</label>
          <div class="auth-code-row">
            <input
              id="second-code"
              v-model="secondaryCode"
              class="ui-input"
              required
              inputmode="numeric"
              autocomplete="one-time-code"
              maxlength="12"
            /><button
              class="ui-button"
              type="button"
              :disabled="
                secondary.sending.value || secondary.cooldown.value > 0
              "
              @click="
                secondary.send(
                  `second_${secondaryType}`,
                  secondaryType,
                  secondaryAccount,
                  phoneCode,
                )
              "
            >
              {{
                secondary.cooldown.value
                  ? `${secondary.cooldown.value}s`
                  : "获取验证码"
              }}
            </button>
          </div>
        </div>
        <FormFeedback :message="secondary.error.value" /><FormFeedback
          :message="secondary.sent.value"
          tone="success"
        />
        <button
          class="ui-button ui-button-primary"
          :disabled="busy"
          type="submit"
        >
          验证并登录</button
        ><button class="auth-text-button" type="button" @click="challenge = []">
          返回登录
        </button>
      </section>
    </form>
  </AuthLayout>
</template>
