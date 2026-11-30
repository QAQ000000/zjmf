<script setup lang="ts">
withDefaults(
  defineProps<{ message?: string; tone?: "error" | "success" | "info" }>(),
  { message: "", tone: "error" },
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
