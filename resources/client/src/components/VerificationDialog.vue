<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from "vue";
import { request, errorMessage } from "@/api/http";
import UiDialog from "./UiDialog.vue";
import ActionFeedback from "./ActionFeedback.vue";
const props = defineProps<{ account?: string }>();
const emit = defineEmits<{ verified: []; close: [] }>();
const formId = useId(),
  phoneCode = ref("+86"),
  account = ref(props.account ?? ""),
  code = ref(""),
  error = ref(""),
  success = ref(""),
  pending = ref(false),
  cooldown = ref(0);
const initialFocus = computed(() =>
  account.value
    ? '[autocomplete="one-time-code"]'
    : "[data-verification-account]",
);
let timer: ReturnType<typeof setInterval> | undefined,
  controller: AbortController | undefined,
  disposed = false;
async function send() {
  if (pending.value || cooldown.value) return;
  pending.value = true;
  error.value = "";
  controller = new AbortController();
  try {
    await request("/code", {
      method: "POST",
      signal: controller.signal,
      body: {
        action: account.value.includes("@") ? "second_email" : "second_phone",
        type: account.value.includes("@") ? "email" : "phone",
        account: account.value,
        phone_code: phoneCode.value,
      },
    });
    if (disposed) return;
    success.value = "验证码已发送";
    cooldown.value = 60;
    timer = setInterval(() => {
      if (--cooldown.value <= 0) {
        clearInterval(timer);
        timer = undefined;
      }
    }, 1000);
  } catch (failure) {
    if (!disposed) error.value = errorMessage(failure);
  } finally {
    if (!disposed) pending.value = false;
  }
}
async function verify() {
  if (pending.value) return;
  pending.value = true;
  error.value = "";
  controller = new AbortController();
  try {
    await request("/second_verify", {
      method: "POST",
      signal: controller.signal,
      body: { account: account.value, code: code.value },
    });
    if (!disposed) emit("verified");
  } catch (failure) {
    if (!disposed) error.value = errorMessage(failure);
  } finally {
    if (!disposed) pending.value = false;
  }
}
onBeforeUnmount(() => {
  disposed = true;
  controller?.abort();
  if (timer) clearInterval(timer);
});
</script>
<template>
  <UiDialog
    :open="true"
    title="安全验证"
    :pending="pending"
    :initial-focus="initialFocus"
    @update:open="!$event && emit('close')"
  >
    <p>请通过已绑定的手机号或邮箱完成验证，然后重新确认本次操作。</p>
    <form :id="formId" @submit.prevent="verify">
      <label class="ui-field"
        >已绑定的手机号 / 邮箱<input
          v-model="account"
          class="ui-input"
          data-verification-account
          required
          autocomplete="username"
          :disabled="pending"
      /></label>
      <label v-if="!account.includes('@')" class="ui-field"
        >国家 / 地区区号<input
          v-model="phoneCode"
          class="ui-input"
          required
          placeholder="+86"
          inputmode="tel"
          :disabled="pending"
      /></label>
      <label class="ui-field"
        >验证码
        <div class="ui-inline">
          <input
            v-model="code"
            class="ui-input"
            required
            autocomplete="one-time-code"
            :disabled="pending"
          /><button
            type="button"
            class="ui-button"
            :disabled="pending || !account || cooldown > 0"
            @click="send"
          >
            {{ cooldown ? `${cooldown}s后重新获取` : "发送验证码" }}
          </button>
        </div></label
      >
      <ActionFeedback :error="error" :success="success" />
    </form>
    <template #footer
      ><button
        type="button"
        class="ui-button"
        :disabled="pending"
        @click="emit('close')"
      >
        取消</button
      ><button
        :form="formId"
        type="submit"
        class="ui-button ui-button--primary"
        :disabled="pending"
      >
        {{ pending ? "正在处理…" : "验证" }}
      </button></template
    >
  </UiDialog>
</template>
