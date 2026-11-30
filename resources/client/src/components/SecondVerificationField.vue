<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useId } from "vue";
import { errorMessage, request } from "@/api/http";
const inputId = useId();
const props = defineProps<{ action: string }>();
const code = defineModel<string>({ default: "" });
const type = defineModel<string>("type", { default: "email" });
const channels = ref<{ name: string; name_zh?: string; account?: string }[]>(
  [],
);
const error = ref("");
const sent = ref(false);
const sending = ref(false);
const cooldown = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(async () => {
  try {
    const result = await request<{ allow_type: typeof channels.value }>(
      "/security/second-verification",
    );
    channels.value = result.data.allow_type ?? [];
    if (
      channels.value.length &&
      !channels.value.some((item) => item.name === type.value)
    )
      type.value = channels.value[0]!.name;
  } catch (failure) {
    error.value = errorMessage(failure);
  }
});
async function send() {
  if (sending.value || cooldown.value) return;
  error.value = "";
  sending.value = true;
  sent.value = false;
  try {
    await request("/security/second-verification/send", {
      method: "POST",
      body: { action: props.action, type: type.value },
    });
    sent.value = true;
    cooldown.value = 60;
    timer = setInterval(() => {
      if (--cooldown.value <= 0) {
        clearInterval(timer);
        timer = undefined;
      }
    }, 1000);
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    sending.value = false;
  }
}
onBeforeUnmount(() => {
  if (timer) clearInterval(timer);
});
</script>
<template>
  <div class="ui-field second-verification">
    <label :for="inputId">安全验证码</label>
    <div class="second-verification-row">
      <select v-model="type" class="ui-select" aria-label="安全验证方式">
        <option v-if="!channels.length" value="email">邮箱</option>
        <option
          v-for="channel in channels"
          :key="channel.name"
          :value="channel.name"
        >
          {{ channel.name_zh || channel.name }} {{ channel.account }}
        </option></select
      ><input
        :id="inputId"
        v-model="code"
        class="ui-input"
        autocomplete="one-time-code"
        inputmode="numeric"
        placeholder="安全验证码"
      /><button
        class="ui-button"
        type="button"
        :disabled="sending || cooldown > 0"
        @click="send"
      >
        {{ cooldown ? `${cooldown}s` : "发送验证码" }}
      </button>
    </div>
    <small v-if="sent" role="status">验证码已发送至绑定账号</small
    ><small v-if="error" role="alert">{{ error }}</small>
  </div>
</template>
<style scoped>
.second-verification-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(110px, 1fr) auto;
  gap: var(--space-2);
}
@media (max-width: 600px) {
  .second-verification-row {
    grid-template-columns: minmax(0, 1fr) auto;
  }
  .second-verification-row select {
    grid-column: 1/-1;
  }
}
</style>
