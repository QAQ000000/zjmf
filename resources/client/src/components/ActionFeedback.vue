<script setup lang="ts">
import { watch } from "vue";
import { toast } from "@/composables/useOverlay";
const props = defineProps<{ error?: string; success?: string }>();
watch(
  () => props.error,
  (message) => {
    if (message) toast.error(message);
  },
  { immediate: true },
);
watch(
  () => props.success,
  (message) => {
    if (message) toast.success(message);
  },
  { immediate: true },
);
</script>
<template>
  <p v-if="error" class="ui-notice ui-notice--danger" role="alert">
    {{ error }}
  </p>
  <p v-if="success" class="ui-notice ui-notice--success" role="status">
    {{ success }}
  </p>
</template>
