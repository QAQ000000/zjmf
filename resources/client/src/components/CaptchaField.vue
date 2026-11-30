<script setup lang="ts">
import { onMounted, ref, useId } from "vue";
import { RefreshCw } from "@lucide/vue";
import { errorMessage, request } from "@/api/http";
const inputId = useId();
const model = defineModel<string>({ default: "" });
const emit = defineEmits<{ token: [value: string] }>();
const image = ref("");
const busy = ref(false);
const error = ref("");
async function refresh() {
  if (busy.value) return;
  busy.value = true;
  model.value = "";
  emit("token", "");
  error.value = "";
  try {
    const result = await request<{ img: string; idtoken: string }>("/captcha");
    const source = result.data.img.replace(
      /^data:png;base64,/i,
      "data:image/png;base64,",
    );
    if (
      !/^data:image\/(?:png|jpeg|gif|webp);base64,[a-z\d+/=\s]+$/i.test(source)
    )
      throw new Error("验证码图片格式无效");
    image.value = source;
    emit("token", result.data.idtoken);
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
onMounted(refresh);
defineExpose({ refresh });
</script>
<template>
  <div class="ui-field">
    <label :for="inputId">图形验证码</label>
    <div class="captcha-row">
      <input
        :id="inputId"
        v-model="model"
        class="ui-input"
        required
        autocomplete="off"
        maxlength="12"
        placeholder="请输入图形验证码"
      />
      <button
        class="captcha-image ui-button"
        type="button"
        :disabled="busy"
        aria-label="刷新图形验证码"
        @click="refresh"
      >
        <span v-if="busy" class="ui-spinner" />
        <img v-else-if="image" :src="image" alt="图形验证码，点击刷新" />
        <RefreshCw v-else :size="18" aria-hidden="true" />
      </button>
    </div>
    <small v-if="error" role="alert"
      >{{ error }}
      <button class="auth-text-button" type="button" @click="refresh">
        重新加载
      </button></small
    >
  </div>
</template>
<style scoped>
.captcha-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 130px;
  gap: var(--space-3);
}
.captcha-image {
  padding: 0;
  overflow: hidden;
  background: var(--color-surface);
  min-height: 46px;
}
.captcha-image img {
  width: 100%;
  max-height: 46px;
  object-fit: contain;
}
</style>
