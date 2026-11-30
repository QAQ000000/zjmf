<script setup lang="ts">
import { ref } from "vue";
import { Paperclip, X } from "@lucide/vue";
import { errorMessage, request } from "@/api/http";
const model = defineModel<string[]>({ default: () => [] });
const busy = ref(false);
const error = ref("");
const names = ref<Record<string, string>>({});
async function upload(event: Event) {
  const input = event.target as HTMLInputElement;
  if (!input.files?.length || busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    for (const file of Array.from(input.files)) {
      const body = new FormData();
      body.append("file", file);
      const result = await request<{ savename: string }>(
        "/tickets/attachments",
        { method: "POST", body },
      );
      if (!result.data?.savename) throw new Error("附件上传未返回文件标识");
      names.value[result.data.savename] = file.name;
      model.value = [...model.value, result.data.savename];
    }
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
    input.value = "";
  }
}
</script>
<template>
  <div class="ui-field">
    <label>附件</label>
    <label class="attachment-upload ui-button"
      ><Paperclip :size="16" aria-hidden="true" />{{
        busy ? "正在上传…" : "添加附件"
      }}<input
        type="file"
        multiple
        :disabled="busy"
        aria-label="上传工单附件"
        @change="upload"
    /></label>
    <small>文件类型和大小由服务器校验，上传完成后随工单一起提交。</small>
    <div v-if="model.length" class="ui-stack">
      <div v-for="item in model" :key="item" class="ui-between">
        <span>{{ names[item] || item }}</span
        ><button
          class="ui-icon-button"
          type="button"
          :aria-label="`移除附件 ${names[item] || item}`"
          @click="model = model.filter((value) => value !== item)"
        >
          <X :size="16" aria-hidden="true" />
        </button>
      </div>
    </div>
    <p v-if="error" class="ui-feedback ui-feedback-error" role="alert">
      {{ error }}
    </p>
  </div>
</template>
<style scoped>
.attachment-upload {
  width: max-content;
  position: relative;
  overflow: hidden;
  cursor: pointer;
}
.attachment-upload input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%;
}
</style>
