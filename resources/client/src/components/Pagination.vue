<script setup lang="ts">
import { computed } from "vue";
const props = defineProps<{ page: number; total: number; limit: number }>();
const emit = defineEmits<{ "update:page": [page: number] }>();
const pages = computed(() =>
  Math.max(1, Math.ceil(Number(props.total) / props.limit)),
);
</script>
<template>
  <nav class="ui-pagination" aria-label="分页">
    <span>共 {{ total }} 条</span
    ><button
      class="ui-button"
      :disabled="page <= 1"
      @click="emit('update:page', page - 1)"
    >
      上一页</button
    ><span>{{ page }} / {{ pages }}</span
    ><button
      class="ui-button"
      :disabled="page >= pages"
      @click="emit('update:page', page + 1)"
    >
      下一页
    </button>
  </nav>
</template>
