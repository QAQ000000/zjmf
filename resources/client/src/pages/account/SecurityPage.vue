<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { KeyRound, Mail, Phone, ShieldCheck } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { useVerificationCode } from "@/composables/useAuthOptions";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import CaptchaField from "@/components/CaptchaField.vue";
import OauthBindingsPanel from "@/components/OauthBindingsPanel.vue";
import SecondVerificationField from "@/components/SecondVerificationField.vue";
interface SecurityData {
  email: string;
  phone: string;
  phone_code: string;
  has_password: boolean;
  second_verify: number | boolean;
  allow_second_verify: boolean;
  can_change_password: boolean;
  password_captcha: boolean;
  email_remind: boolean;
  sms_remind: boolean;
  second_verify_actions?: string[];
  login_sms_alert: number;
  login_email_alert: number;
  captcha?: {
    password?: boolean;
    bind_phone?: boolean;
    bind_email?: boolean;
    login_notice_email?: boolean;
    login_notice_phone?: boolean;
  };
  sms_country?: { phone_code: string; link: string }[];
}
const router = useRouter();
const auth = useAuthStore();
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<SecurityData>(ref("/security"));
const error = ref("");
const success = ref("");
const busy = ref("");
const password = reactive({
  old_password: "",
  new_password: "",
  confirm: "",
  code: "",
  type: "email",
  captcha: "",
  idtoken: "",
});
const binding = reactive({
  type: "email",
  account: "",
  phone_code: "86",
  code: "",
  captcha: "",
  idtoken: "",
});
const bindingCodes = useVerificationCode();
const noticeCodes = useVerificationCode();
const noticeType = ref("email");
const noticeCode = ref("");
const noticeCaptcha = ref("");
const noticeCaptchaToken = ref("");
const needsNoticeCaptcha = computed(() =>
  noticeType.value === "email"
    ? data.value?.captcha?.login_notice_email
    : data.value?.captcha?.login_notice_phone,
);
watch(noticeType, () => {
  noticeCode.value = "";
  noticeCaptcha.value = "";
  noticeCaptchaToken.value = "";
});
const secondCode = ref("");
const secondType = ref("email");
const isPrimary = computed(() => auth.bootstrap?.auth.contact_id === 0);
const passwordSecond = computed(() =>
  Boolean(
    data.value?.second_verify &&
    data.value?.second_verify_actions?.includes("modify_password"),
  ),
);
const bindingCaptcha = computed(() =>
  binding.type === "phone"
    ? data.value?.captcha?.bind_phone
    : data.value?.captcha?.bind_email,
);
function resetBinding() {
  binding.account = "";
  binding.code = "";
  binding.captcha = "";
  binding.idtoken = "";
}
async function perform(action: string, work: () => Promise<void>) {
  if (busy.value) return;
  busy.value = action;
  error.value = "";
  success.value = "";
  try {
    await work();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = "";
  }
}
async function changePassword() {
  if (password.new_password !== password.confirm) {
    error.value = "两次输入的密码不一致";
    return;
  }
  await perform("password", async () => {
    await request("/password", {
      method: "PUT",
      body: {
        old_password: password.old_password,
        new_password: password.new_password,
        code: password.code,
        captcha: password.captcha,
        idtoken: password.idtoken,
      },
    });
    password.old_password = "";
    password.new_password = "";
    password.confirm = "";
    auth.clear();
    await router.replace({ name: "login" });
  });
}
async function bind() {
  await perform("binding", async () => {
    await request(binding.type === "email" ? "/email_bind" : "/phone_bind", {
      method: "PUT",
      body: {
        [binding.type]: binding.account,
        phone_code: binding.phone_code,
        code: binding.code,
      },
    });
    success.value = "绑定信息已更新";
    binding.account = "";
    binding.code = "";
    await reload();
  });
}
async function toggleSecond() {
  await perform("second", async () => {
    await request("/security/second-verification", {
      method: "PUT",
      body: {
        second_verify: data.value?.second_verify ? 0 : 1,
        code: secondCode.value,
        type: secondType.value,
      },
    });
    success.value = "二次验证设置已更新";
    secondCode.value = "";
    await reload();
  });
}
function chooseNotice(type: string) {
  noticeType.value = type;
  const enabled =
    type === "email" ? data.value?.email_remind : data.value?.sms_remind;
  if (!enabled) void updateNotice(type);
}
async function updateNotice(type: string) {
  const enabled =
    type === "email" ? data.value?.email_remind : data.value?.sms_remind;
  await perform("notice", async () => {
    await request("/login_notice", {
      method: "PUT",
      body: { type, status: enabled ? 0 : 1, code: noticeCode.value },
    });
    success.value = "登录提醒设置已更新";
    noticeCode.value = "";
    await reload();
  });
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>账号安全</h1>
        <p>密码、联系绑定与登录安全设置</p>
      </div>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    /><PageState :loading="loading" :error="loadError" @retry="reload"
      ><template v-if="data"
        ><div class="security-overview ui-card">
          <ShieldCheck :size="32" aria-hidden="true" />
          <div>
            <h2>保护您的账号</h2>
            <p class="ui-muted">
              邮箱 {{ data.email || "未绑定" }} · 手机
              {{ data.phone || "未绑定" }}
            </p>
          </div>
          <RouterLink to="/verification" class="ui-button">实名认证</RouterLink>
        </div>
        <section v-if="isPrimary && data.can_change_password" class="ui-card">
          <h2 class="ui-section-heading">
            <KeyRound :size="18" aria-hidden="true" />{{
              data.has_password ? "修改登录密码" : "设置登录密码"
            }}
          </h2>
          <form class="ui-form security-form" @submit.prevent="changePassword">
            <div v-if="data.has_password" class="ui-field">
              <label for="security-old-password">当前密码</label
              ><input
                id="security-old-password"
                v-model="password.old_password"
                class="ui-input"
                type="password"
                autocomplete="current-password"
                required
                minlength="6"
                maxlength="32"
              />
            </div>
            <div class="ui-field">
              <label for="security-new-password">新密码</label
              ><input
                id="security-new-password"
                v-model="password.new_password"
                class="ui-input"
                type="password"
                autocomplete="new-password"
                required
                minlength="6"
                maxlength="32"
              />
            </div>
            <div class="ui-field">
              <label for="security-confirm-password">确认新密码</label
              ><input
                id="security-confirm-password"
                v-model="password.confirm"
                class="ui-input"
                type="password"
                autocomplete="new-password"
                required
                minlength="6"
                maxlength="32"
              />
            </div>
            <CaptchaField
              v-if="data.password_captcha"
              v-model="password.captcha"
              @token="password.idtoken = $event"
            /><SecondVerificationField
              v-if="passwordSecond"
              v-model="password.code"
              v-model:type="password.type"
              action="modify_password"
            />
            <div class="ui-actions">
              <button
                class="ui-button ui-button-primary"
                type="submit"
                :disabled="Boolean(busy)"
              >
                保存新密码
              </button>
            </div>
            <small class="ui-muted">修改密码后需要重新登录。</small>
          </form>
        </section>
        <section class="ui-card">
          <h2 class="ui-section-heading">
            <Mail :size="18" aria-hidden="true" />邮箱与手机绑定
          </h2>
          <form class="ui-form security-form" @submit.prevent="bind">
            <div class="ui-field">
              <label for="binding-type">绑定类型</label
              ><select
                id="binding-type"
                v-model="binding.type"
                class="ui-select"
                @change="resetBinding"
              >
                <option value="email">邮箱</option>
                <option value="phone">手机</option>
              </select>
            </div>
            <div class="ui-field">
              <label for="binding-account">{{
                binding.type === "email" ? "新的邮箱地址" : "新的手机号码"
              }}</label>
              <div :class="{ 'auth-phone-row': binding.type === 'phone' }">
                <input
                  v-if="binding.type === 'phone'"
                  v-model="binding.phone_code"
                  class="ui-input"
                  aria-label="手机区号"
                  inputmode="numeric"
                  placeholder="86"
                /><input
                  id="binding-account"
                  v-model="binding.account"
                  class="ui-input"
                  :type="binding.type === 'email' ? 'email' : 'tel'"
                  required
                  autocomplete="off"
                />
              </div>
            </div>
            <CaptchaField
              v-if="bindingCaptcha"
              :key="binding.type"
              v-model="binding.captcha"
              @token="binding.idtoken = $event"
            />
            <div class="ui-field">
              <label for="binding-code">验证码</label>
              <div class="auth-code-row">
                <input
                  id="binding-code"
                  v-model="binding.code"
                  class="ui-input"
                  required
                  autocomplete="one-time-code"
                  inputmode="numeric"
                /><button
                  class="ui-button"
                  type="button"
                  :disabled="
                    bindingCodes.sending.value ||
                    bindingCodes.cooldown.value > 0
                  "
                  @click="
                    bindingCodes.send(
                      `bind_${binding.type}`,
                      binding.type,
                      binding.account,
                      binding.phone_code,
                      binding.captcha,
                      binding.idtoken,
                    )
                  "
                >
                  {{
                    bindingCodes.cooldown.value
                      ? `${bindingCodes.cooldown.value}s`
                      : "发送验证码"
                  }}
                </button>
              </div>
            </div>
            <FormFeedback :message="bindingCodes.error.value" /><FormFeedback
              :message="bindingCodes.sent.value"
              tone="success"
            />
            <div class="ui-actions">
              <button
                class="ui-button ui-button-primary"
                type="submit"
                :disabled="Boolean(busy)"
              >
                确认绑定
              </button>
            </div>
          </form>
        </section>
        <section v-if="data.allow_second_verify" class="ui-card">
          <h2>敏感操作二次验证</h2>
          <p class="ui-description">
            当前{{
              data.second_verify ? "已启用" : "未启用"
            }}，二次验证按站点配置应用于登录或敏感操作。
          </p>
          <form class="ui-form security-form" @submit.prevent="toggleSecond">
            <SecondVerificationField
              v-if="data.second_verify"
              v-model="secondCode"
              v-model:type="secondType"
              action="closed"
            />
            <div class="ui-actions">
              <button class="ui-button" type="submit" :disabled="Boolean(busy)">
                {{ data.second_verify ? "关闭二次验证" : "启用二次验证" }}
              </button>
            </div>
          </form>
        </section>
        <section class="ui-card">
          <h2>登录提醒</h2>
          <p class="ui-description">
            账号登录后，通过已绑定的联系方式接收提醒。
          </p>
          <div class="ui-form security-form">
            <div class="ui-between">
              <span class="ui-inline"
                ><Mail :size="17" aria-hidden="true" />邮箱提醒：{{
                  data.email_remind ? "已开启" : "已关闭"
                }}</span
              ><button
                class="ui-button"
                :disabled="Boolean(busy)"
                @click="chooseNotice('email')"
              >
                {{ data.email_remind ? "关闭需验证码" : "开启" }}
              </button>
            </div>
            <div class="ui-between">
              <span class="ui-inline"
                ><Phone :size="17" aria-hidden="true" />短信提醒：{{
                  data.sms_remind ? "已开启" : "已关闭"
                }}</span
              ><button
                class="ui-button"
                :disabled="Boolean(busy)"
                @click="chooseNotice('phone')"
              >
                {{ data.sms_remind ? "关闭需验证码" : "开启" }}
              </button>
            </div>
            <form
              v-if="
                noticeType === 'email' ? data.email_remind : data.sms_remind
              "
              class="ui-field"
              @submit.prevent="updateNotice(noticeType)"
            >
              <CaptchaField
                v-if="needsNoticeCaptcha"
                :key="noticeType"
                v-model="noticeCaptcha"
                @token="noticeCaptchaToken = $event"
              />
              <label for="notice-code"
                >关闭{{
                  noticeType === "email" ? "邮箱" : "短信"
                }}提醒的验证码</label
              >
              <div class="auth-code-row">
                <input
                  id="notice-code"
                  v-model="noticeCode"
                  class="ui-input"
                  required
                  inputmode="numeric"
                  autocomplete="one-time-code"
                /><button
                  class="ui-button"
                  type="button"
                  :disabled="
                    noticeCodes.sending.value || noticeCodes.cooldown.value > 0
                  "
                  @click="
                    noticeCodes.send(
                      `login_notice_${noticeType}`,
                      noticeType,
                      noticeType === 'email' ? data.email : data.phone,
                      data.phone_code,
                      noticeCaptcha,
                      noticeCaptchaToken,
                    )
                  "
                >
                  {{
                    noticeCodes.cooldown.value
                      ? `${noticeCodes.cooldown.value}s`
                      : "发送验证码"
                  }}
                </button>
              </div>
              <FormFeedback :message="noticeCodes.error.value" /><FormFeedback
                :message="noticeCodes.sent.value"
                tone="success"
              /><button
                class="ui-button"
                :disabled="Boolean(busy)"
                type="submit"
              >
                确认关闭提醒
              </button>
            </form>
          </div>
        </section>
        <OauthBindingsPanel v-if="isPrimary" /> </template
    ></PageState>
  </div>
</template>
<style scoped>
.security-overview {
  display: flex;
  align-items: center;
  gap: var(--space-5);
}
.security-overview > svg {
  color: var(--color-brand);
  flex-shrink: 0;
}
.security-overview > .ui-button {
  margin-left: auto;
}
.security-form {
  max-width: 620px;
  margin-top: var(--space-5);
}
@media (max-width: 600px) {
  .security-overview {
    flex-wrap: wrap;
  }
  .security-overview > .ui-button {
    margin-left: 0;
  }
}
</style>
