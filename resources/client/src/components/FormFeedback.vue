<script setup lang="ts">
import { watch } from "vue";
import { toast } from "@/composables/useOverlay";
const props = withDefaults(
  defineProps<{ message?: string; tone?: "error" | "success" | "info" }>(),
  { message: "", tone: "error" },
);
watch(
  () => [props.message, props.tone] as const,
  ([message, tone]) => {
    if (message) toast[tone](message);
  },
  { immediate: true },
);
</script>
<template>
  <p
    v-if="message"
    :class="['ui-feedback', `ui-feedback-${tone}`]"
    :role="tone === 'error' ? 'alert' : 'status'"
  >
    {{ message }}
  </p>
</template>
