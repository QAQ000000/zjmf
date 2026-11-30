<script setup lang="ts">
import { ref } from "vue";
import { request, errorMessage } from "@/api/http";
import ActionFeedback from "./ActionFeedback.vue";
const props = defineProps<{ account?: string }>();
const emit = defineEmits<{ verified: []; close: [] }>();
const phoneCode = ref("+86");
const account = ref(props.account ?? ""),
  code = ref(""),
  error = ref(""),
  success = ref(""),
  pending = ref(false);
async function send() {
  pending.value = true;
  error.value = "";
  try {
    await request("/code", {
      method: "POST",
      body: {
        action: account.value.includes("@") ? "second_email" : "second_phone",
        type: account.value.includes("@") ? "email" : "phone",
        account: account.value,
        phone_code: phoneCode.value,
      },
    });
    success.value = "验证码已发送";
  } catch (e) {
    error.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
async function verify() {
  pending.value = true;
  error.value = "";
  try {
    await request("/second_verify", {
      method: "POST",
      body: { account: account.value, code: code.value },
    });
    emit("verified");
  } catch (e) {
    error.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
</script>
<template>
  <div class="ui-modal-backdrop" @keydown.esc="emit('close')">
    <section
      class="ui-modal ui-card"
      role="dialog"
      aria-modal="true"
      aria-labelledby="second-verify-title"
    >
      <h2 id="second-verify-title">安全验证</h2>
      <p>请通过已绑定的手机号或邮箱完成验证，然后重新确认本次操作。</p>
      <form @submit.prevent="verify">
        <label class="ui-field"
          >已绑定的手机号 / 邮箱<input
            v-model="account"
            class="ui-input"
            required
            autocomplete="username" /></label
        ><label v-if="!account.includes('@')" class="ui-field"
          >国家 / 地区区号<input
            v-model="phoneCode"
            class="ui-input"
            required
            placeholder="+86"
            inputmode="tel" /></label
        ><label class="ui-field"
          >验证码
          <div class="ui-inline">
            <input
              v-model="code"
              class="ui-input"
              required
              autocomplete="one-time-code"
            /><button
              type="button"
              class="ui-button"
              :disabled="pending || !account"
              @click="send"
            >
              发送验证码
            </button>
          </div></label
        ><ActionFeedback :error="error" :success="success" />
        <div class="ui-actions">
          <button type="button" class="ui-button" @click="emit('close')">
            取消</button
          ><button
            type="submit"
            class="ui-button ui-button--primary"
            :disabled="pending"
          >
            验证
          </button>
        </div>
      </form>
    </section>
  </div>
</template>
