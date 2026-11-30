<script setup lang="ts">
import { onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import AuthLayout from "@/layouts/AuthLayout.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import { ApiError, errorMessage, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { useVerificationCode } from "@/composables/useAuthOptions";
import { setPendingOauthLink } from "@/utils/oauth";
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const grant = typeof route.query.grant === "string" ? route.query.grant : "";
const busy = ref(false);
const error = ref("");
const linking = ref(false);
const provider = ref("");
const channels = ref<{ name: string; name_zh?: string; account?: string }[]>(
  [],
);
const verificationType = ref("email");
const account = ref("");
const phoneCode = ref("86");
const code = ref("");
const verification = useVerificationCode();
interface Exchange {
  bound?: boolean;
  requires_binding?: boolean;
  link_ticket?: string;
  provider?: string;
  requires_verification?: boolean;
  channels?: typeof channels.value;
}
async function exchange() {
  if (busy.value) return;
  if (!grant) {
    error.value = "授权回调缺少有效凭据，请重新发起登录";
    return;
  }
  busy.value = true;
  error.value = "";
  try {
    const result = await request<Exchange>("/oauth/exchange", {
      method: "POST",
      body: { grant },
    });
    if (result.jwt) {
      await auth.acceptExternal(result);
      await router.replace("/dashboard");
    } else if (result.data?.bound) {
      await auth.initialize(true);
      await router.replace("/security");
    } else if (result.data?.requires_binding && result.data.link_ticket) {
      provider.value = result.data.provider ?? "第三方账号";
      setPendingOauthLink({
        ticket: result.data.link_ticket,
        provider: provider.value,
      });
      linking.value = true;
    } else {
      error.value = "授权结果无效，请重新发起登录";
    }
  } catch (failure) {
    if (
      failure instanceof ApiError &&
      failure.status === 409 &&
      failure.payload.data &&
      typeof failure.payload.data === "object"
    ) {
      const challenge = failure.payload.data as Exchange;
      if (challenge.requires_verification) {
        channels.value = challenge.channels ?? [];
        verificationType.value = channels.value[0]?.name ?? "email";
        return;
      }
    }
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function verify() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/second_verify", {
      method: "POST",
      body: { account: account.value.trim(), code: code.value },
    });
    channels.value = [];
  } catch (failure) {
    error.value = errorMessage(failure);
    return;
  } finally {
    busy.value = false;
  }
  await exchange();
}
onMounted(() => {
  if (grant)
    window.history.replaceState(
      window.history.state,
      "",
      "/client/auth/callback",
    );
  void exchange();
});
</script>
<template>
  <AuthLayout title="第三方账号授权" description="安全确认后进入统一用户中心"
    ><div class="ui-stack">
      <div v-if="busy" class="ui-loading">
        <span class="ui-spinner" />正在处理授权结果…
      </div>
      <FormFeedback :message="error" /><template v-if="linking"
        ><h2>关联您的账号</h2>
        <p class="ui-muted">
          {{ provider }}
          尚未关联本站账号。请先登录或注册，再在账号安全页面确认关联。
        </p>
        <RouterLink
          :to="{ name: 'login', query: { redirect: '/client/security' } }"
          class="ui-button ui-button-primary"
          >登录并关联</RouterLink
        ><RouterLink
          :to="{ name: 'register', query: { redirect: '/client/security' } }"
          class="ui-button"
          >注册并关联</RouterLink
        ></template
      >
      <form
        v-else-if="channels.length"
        class="auth-form"
        @submit.prevent="verify"
      >
        <h2>登录安全验证</h2>
        <div class="ui-field">
          <label for="oauth-verification-type">验证方式</label
          ><select
            id="oauth-verification-type"
            v-model="verificationType"
            class="ui-select"
          >
            <option
              v-for="channel in channels"
              :key="channel.name"
              :value="channel.name"
            >
              {{ channel.name_zh || channel.name }} {{ channel.account }}
            </option>
          </select>
        </div>
        <div class="ui-field">
          <label for="oauth-verification-account"
            >请输入已绑定的{{
              verificationType === "email" ? "邮箱" : "手机号码"
            }}</label
          ><input
            id="oauth-verification-account"
            v-model="account"
            class="ui-input"
            :type="verificationType === 'email' ? 'email' : 'tel'"
            required
            autocomplete="off"
          />
        </div>
        <div v-if="verificationType === 'phone'" class="ui-field">
          <label for="oauth-phone-code">国际区号</label
          ><input
            id="oauth-phone-code"
            v-model="phoneCode"
            class="ui-input"
            required
            inputmode="numeric"
          />
        </div>
        <div class="ui-field">
          <label for="oauth-code">验证码</label>
          <div class="auth-code-row">
            <input
              id="oauth-code"
              v-model="code"
              class="ui-input"
              required
              autocomplete="one-time-code"
              inputmode="numeric"
            /><button
              class="ui-button"
              type="button"
              :disabled="
                verification.sending.value || verification.cooldown.value > 0
              "
              @click="
                verification.send(
                  `second_${verificationType}`,
                  verificationType,
                  account,
                  phoneCode,
                )
              "
            >
              {{
                verification.cooldown.value
                  ? `${verification.cooldown.value}s`
                  : "获取验证码"
              }}
            </button>
          </div>
        </div>
        <FormFeedback :message="verification.error.value" /><FormFeedback
          :message="verification.sent.value"
          tone="success"
        /><button
          class="ui-button ui-button-primary"
          type="submit"
          :disabled="busy"
        >
          验证并登录
        </button>
      </form>
      <RouterLink
        v-if="!busy && !linking && !channels.length"
        :to="{ name: 'login' }"
        class="ui-button"
        >返回登录</RouterLink
      >
    </div></AuthLayout
  >
</template>
