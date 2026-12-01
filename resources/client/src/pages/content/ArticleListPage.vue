<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { Search, BookOpen, Newspaper, ChevronRight } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { date } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
const route = useRoute(),
  kind = computed(() =>
    route.meta.kind === "knowledgebase" ? "knowledgebase" : "news",
  ),
  category = ref(0),
  search = ref(""),
  keyword = ref(""),
  page = ref(1),
  limit = 20;
interface Article {
  id: number;
  title: string;
  description?: string;
  public_time?: number;
  push_time?: number;
}
const { data, loading, error, reload } = useResource<{
  list: Article[];
  total: number;
  categories: { id: number; name: string }[];
}>(
  computed(() => `/public/${kind.value}`),
  computed(() => ({
    page: page.value,
    limit,
    category: category.value,
    search: keyword.value,
  })),
);
watch([category, keyword, kind], () => (page.value = 1));
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">
        {{ kind === "news" ? "新闻公告" : "帮助中心" }}
      </h1>
      <p>
        {{
          kind === "news" ? "站点动态与服务公告" : "查找使用文档与常见问题解答"
        }}
      </p>
    </div>
    <form class="ui-search" @submit.prevent="keyword = search">
      <Search :size="16" /><input
        v-model="search"
        aria-label="搜索文章"
        placeholder="搜索文章"
       class="ui-input" /><button class="ui-button">搜索</button>
    </form>
  </header>
  <section class="ui-card">
    <div class="ui-tabs">
      <button class="ui-tab" :class="{ active: category === 0 }" @click="category = 0">
        全部</button
      ><button
        v-for="cate in data?.categories ?? []"
        :key="cate.id"
        class="ui-tab" :class="{ active: category === cate.id }"
        @click="category = cate.id"
      >
        {{ cate.name }}
      </button>
    </div>
    <PageState
      :loading="loading"
      :error="error"
      :empty="!data?.list?.length"
      @retry="reload"
      ><div class="article-list">
        <RouterLink
          v-for="article in data?.list"
          :key="article.id"
          :to="`/${kind}/${article.id}`"
          class="article-row"
          ><component :is="kind === 'news' ? Newspaper : BookOpen" :size="22" />
          <div>
            <h2>{{ article.title }}</h2>
            <p class="ui-muted" v-if="article.description">
              {{ article.description }}
            </p>
            <time class="ui-muted">{{
              date(article.public_time ?? article.push_time)
            }}</time>
          </div>
          <ChevronRight :size="16"
        /></RouterLink>
      </div>
      <Pagination v-model:page="page" :total="data?.total ?? 0" :limit="limit"
    /></PageState>
  </section>
</template>
<style scoped>
.article-row {
  display: flex;
  gap: var(--space-4);
  align-items: center;
  padding: var(--space-5) 0;
  border-bottom: 1px solid var(--color-border);
  color: var(--color-text);
}
.article-row > div {
  flex: 1;
  min-width: 0;
}
.article-row h2 {
  font-size: var(--font-size-base);
  margin-bottom: var(--space-2);
}
.article-row time {
  font-size: var(--font-size-xs);
}
</style>
