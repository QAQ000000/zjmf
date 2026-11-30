<script setup lang="ts">
defineProps<{ error?: string; success?: string }>();
</script>
<template>
  <p v-if="error" class="ui-notice ui-notice--danger" role="alert">
    {{ error }}
  </p>
  <p v-if="success" class="ui-notice ui-notice--success" role="status">
    {{ success }}
  </p>
</template>
