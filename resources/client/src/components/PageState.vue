<script setup lang="ts">
defineProps<{
  loading?: boolean;
  error?: string;
  empty?: boolean;
  emptyText?: string;
}>();
defineEmits<{ retry: [] }>();
</script>
<template>
  <div v-if="loading" class="ui-state" role="status" aria-live="polite">
    <span class="ui-spinner" />正在加载…
  </div>
  <div v-else-if="error" class="ui-state ui-error" role="alert">
    <p>{{ error }}</p>
    <button class="ui-button" @click="$emit('retry')">重新加载</button>
  </div>
  <div v-else-if="empty" class="ui-state">
    <p>{{ emptyText || "暂无记录" }}</p>
    <slot name="empty" />
  </div>
  <slot v-else />
</template>
