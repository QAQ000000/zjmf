<script setup lang="ts">
import { computed } from "vue";
import { useRoute } from "vue-router";
import { useResource } from "@/composables/useResource";
import PageState from "@/components/PageState.vue";

const props = withDefaults(
  defineProps<{ embedded?: boolean; panelKey?: string }>(),
  { embedded: false },
);
const route = useRoute();
const { data, loading, error, reload } = useResource<{
  document: string;
  read_only: boolean;
  notice: string;
}>(
  computed(() => `/hosts/${route.params.id}/module/custom`),
  computed(() => ({ key: String(props.panelKey ?? route.params.key) })),
);
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">模块扩展区域</h1>
      <p>当前服务发布的模块内容</p>
    </div>
    <RouterLink :to="`/services/${route.params.id}`" class="ui-button"
      >返回服务详情</RouterLink
    >
  </header>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card">
      <p class="ui-notice ui-notice--info">{{ data?.notice }}</p>
      <iframe
        v-if="data"
        :srcdoc="data.document"
        sandbox=""
        referrerpolicy="no-referrer"
        title="模块隔离只读预览"
        class="module-panel"
      />
      <p class="ui-muted">
        此视图仅显示模块提供的静态内容。需要脚本与表单的第三方扩展必须提供独立的结构化接口后接入。
      </p>
    </section></PageState
  >
</template>
<style scoped>
.module-panel {
  width: 100%;
  min-height: 600px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-control);
  background: var(--color-surface);
}
</style>
