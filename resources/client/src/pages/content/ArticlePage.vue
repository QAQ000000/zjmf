<script setup lang="ts">
import { computed } from "vue";
import { useRoute } from "vue-router";
import { useResource } from "@/composables/useResource";
import { date } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import RichText from "@/components/RichText.vue";
const route = useRoute(),
  kind = computed(() =>
    route.meta.kind === "knowledgebase" ? "knowledgebase" : "news",
  );
const { data, loading, error, reload } = useResource<{
  title: string;
  content: string;
  public_time?: number;
  push_time?: number;
  public_by?: string;
}>(computed(() => `/public/${kind.value}/${route.params.id}`));
</script>
<template>
  <RouterLink :to="`/${kind}`" class="ui-button"
    >返回{{ kind === "news" ? "公告" : "帮助中心" }}</RouterLink
  ><PageState :loading="loading" :error="error" @retry="reload"
    ><article class="ui-card article-document">
      <header>
        <h1>{{ data?.title }}</h1>
        <p class="ui-muted">
          {{ date(data?.public_time ?? data?.push_time) }} {{ data?.public_by }}
        </p>
      </header>
      <RichText :html="data?.content" /></article
  ></PageState>
</template>
<style scoped>
.article-document {
  margin-top: var(--space-5);
}
.article-document header {
  padding-bottom: var(--space-5);
  margin-bottom: var(--space-5);
  border-bottom: 1px solid var(--color-border);
}
</style>
