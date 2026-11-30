<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { UserPlus } from "@lucide/vue";
import AuthLayout from "@/layouts/AuthLayout.vue";
import CaptchaField from "@/components/CaptchaField.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import { errorMessage } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import {
  useAuthOptions,
  useVerificationCode,
} from "@/composables/useAuthOptions";
import type { RegistrationField } from "@/composables/useAuthOptions";
import { safeReturn, safeUrl } from "@/utils/format";
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const {
  options,
  loading,
  error: optionError,
  reload,
} = useAuthOptions("register");
const verification = useVerificationCode();
const mode = ref("");
const account = ref("");
const phoneCode = ref("86");
const password = ref("");
const confirmPassword = ref("");
const code = ref("");
const captcha = ref("");
const idtoken = ref("");
const accepted = ref(false);
const busy = ref(false);
const error = ref("");
const saleId = ref(0);
const system = reactive<Record<string, string>>({
  username: "",
  companyname: "",
  qq: "",
  address1: "",
});
const custom = reactive<Record<string, string>>({});
const captchaRef = ref<InstanceType<typeof CaptchaField> | null>(null);
const modes = computed(() => [
  ...(options.value.register_phone ? [{ id: "phone", label: "手机注册" }] : []),
  ...(options.value.register_email ? [{ id: "email", label: "邮箱注册" }] : []),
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
const method = computed(() =>
  mode.value === "phone"
    ? options.value.register_phone
    : options.value.register_email,
);
const needsCaptcha = computed(() => Number(method.value?.captcha) === 1);
const needsCode = computed(() => Number(method.value?.code) === 1);
const labels: Record<string, string> = {
  username: "用户名",
  companyname: "公司名称",
  qq: "QQ",
  address1: "联系地址",
};
const systemFields = computed(() =>
  (options.value.system_fields ?? []).filter((field) =>
    ["username", "companyname", "qq", "address1"].includes(field.name),
  ),
);
const terms = computed(() => safeUrl(auth.bootstrap?.site.terms_url));
const privacy = computed(() => safeUrl(auth.bootstrap?.site.privacy_url));
const required = (flag: unknown) => Number(flag) === 1 || flag === "on";
function fieldOptions(field: RegistrationField) {
  return Array.isArray(field.fieldoptions)
    ? field.fieldoptions
    : (field.fieldoptions ?? "").split(",").filter(Boolean);
}
async function submit() {
  if (busy.value || !mode.value) return;
  if (password.value !== confirmPassword.value) {
    error.value = "两次输入的密码不一致";
    return;
  }
  if (!accepted.value) {
    error.value = "请先阅读并同意服务条款和隐私政策";
    return;
  }
  busy.value = true;
  error.value = "";
  try {
    const payload = {
      [mode.value]: {
        [mode.value]: account.value.trim(),
        phone_code: phoneCode.value.replace(/^\+/, ""),
        password: password.value,
        code: code.value,
        captcha: captcha.value,
        idtoken: idtoken.value,
        system_fields: { ...system },
        custom_fields: { ...custom },
        sale_id: saleId.value,
      },
    };
    await auth.register(payload);
    password.value = "";
    confirmPassword.value = "";
    await router.replace(safeReturn(route.query.redirect));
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
    title="创建账号"
    description="注册后即可购买产品与管理您的服务"
    compact
  >
    <div v-if="loading" class="ui-loading">
      <span class="ui-spinner" />加载注册方式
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
      当前站点暂未开放注册，请联系管理员。
    </p>
    <form v-else class="auth-form" @submit.prevent="submit">
      <FormFeedback :message="error" />
      <div class="ui-tabs" role="tablist" aria-label="注册方式">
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
        <label for="register-account">{{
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
            id="register-account"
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
      <template v-if="needsCode">
        <div class="ui-field">
          <label for="register-code"
            >{{ mode === "phone" ? "短信" : "邮箱" }}验证码</label
          >
          <div class="auth-code-row">
            <input
              id="register-code"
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
                  `register_${mode}`,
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
      </template>
      <div class="ui-field">
        <label for="register-password">密码</label
        ><input
          id="register-password"
          v-model="password"
          type="password"
          class="ui-input"
          autocomplete="new-password"
          required
          minlength="6"
          maxlength="32"
          placeholder="请输入 6–32 位密码"
        />
      </div>
      <div class="ui-field">
        <label for="register-confirm">确认密码</label
        ><input
          id="register-confirm"
          v-model="confirmPassword"
          type="password"
          class="ui-input"
          autocomplete="new-password"
          required
          minlength="6"
          maxlength="32"
          placeholder="请再次输入密码"
        />
      </div>
      <div v-for="field in systemFields" :key="field.name" class="ui-field">
        <label :for="`system-${field.name}`"
          >{{ field.name_zh || field.title || labels[field.name] || field.name
          }}<span v-if="required(field.require)"> *</span></label
        ><input
          :id="`system-${field.name}`"
          v-model="system[field.name]"
          class="ui-input"
          :required="required(field.require)"
          :maxlength="
            field.name === 'address1'
              ? 100
              : field.name === 'companyname'
                ? 50
                : 20
          "
        />
      </div>
      <div
        v-for="field in options.custom_fields"
        :key="field.id"
        class="ui-field"
      >
        <label :for="`custom-${field.id}`"
          >{{ field.fieldname
          }}<span v-if="required(field.required)"> *</span></label
        >
        <select
          v-if="field.fieldtype === 'dropdown'"
          :id="`custom-${field.id}`"
          v-model="custom[String(field.id)]"
          class="ui-select"
          :required="required(field.required)"
        >
          <option value="">请选择</option>
          <option
            v-for="value in fieldOptions(field)"
            :key="value"
            :value="value"
          >
            {{ value }}
          </option>
        </select>
        <textarea
          v-else-if="field.fieldtype === 'textarea'"
          :id="`custom-${field.id}`"
          v-model="custom[String(field.id)]"
          class="ui-textarea"
          :required="required(field.required)"
        />
        <label v-else-if="field.fieldtype === 'tickbox'" class="ui-checkbox"
          ><input
            :id="`custom-${field.id}`"
            v-model="custom[String(field.id)]"
            type="checkbox"
            true-value="on"
            false-value=""
            :required="required(field.required)"
          />是</label
        >
        <input
          v-else
          :id="`custom-${field.id}`"
          v-model="custom[String(field.id)]"
          class="ui-input"
          :type="field.fieldtype === 'password' ? 'password' : 'text'"
          :required="required(field.required)"
          maxlength="1000"
        />
        <small v-if="field.description">{{ field.description }}</small>
      </div>
      <div v-if="options.sale?.length" class="ui-field">
        <label for="register-sale">专属销售</label
        ><select id="register-sale" v-model="saleId" class="ui-select">
          <option :value="0">自动分配</option>
          <option v-for="sale in options.sale" :key="sale.id" :value="sale.id">
            {{ sale.user_nickname }}
          </option>
        </select>
      </div>
      <label class="ui-checkbox"
        ><input v-model="accepted" type="checkbox" required /><span
          >我已阅读并同意
          <a
            v-if="terms"
            :href="terms"
            target="_blank"
            rel="noopener noreferrer"
            >服务条款</a
          ><span v-else>服务条款</span> 和
          <a
            v-if="privacy"
            :href="privacy"
            target="_blank"
            rel="noopener noreferrer"
            >隐私政策</a
          ><span v-else>隐私政策</span></span
        ></label
      >
      <button
        class="ui-button ui-button-primary"
        type="submit"
        :disabled="busy"
      >
        <span v-if="busy" class="ui-spinner" /><UserPlus
          v-else
          :size="17"
          aria-hidden="true"
        />{{ busy ? "正在注册…" : "注册账号" }}
      </button>
      <div class="auth-footer-links">
        <span
          >已有账号？<RouterLink
            :to="{
              name: 'login',
              query: route.query.redirect
                ? { redirect: route.query.redirect }
                : {},
            }"
            >立即登录</RouterLink
          ></span
        >
      </div>
    </form>
  </AuthLayout>
</template>
