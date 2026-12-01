<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Download, Folder, LockKeyhole } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { downloadFile, errorMessage } from "@/api/http";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface File {
  id: number;
  title: string;
  description: string;
  downloads: number;
  clientsonly: number;
  productdownload: number;
}
const category = ref(0),
  page = ref(1),
  search = ref(""),
  keyword = ref(""),
  failure = ref(""),
  busy = ref<number | null>(null);
const { data, loading, error, reload } = useResource<{
  list: File[];
  total: number;
  categories: { id: number; name: string; file_count: number }[];
}>(
  ref("/public/downloads"),
  computed(() => ({
    category: category.value,
    page: page.value,
    limit: 20,
    search: keyword.value,
  })),
);
watch([category, keyword], () => (page.value = 1));
async function download(file: File) {
  if (busy.value !== null) return;
  busy.value = file.id;
  failure.value = "";
  try {
    await downloadFile(`/public/downloads/${file.id}/file`, file.title);
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = null;
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">资源下载</h1>
      <p>查找文档、客户端与产品支持文件。</p>
    </div>
    <form class="ui-search" @submit.prevent="keyword = search">
      <input
        v-model="search"
        placeholder="搜索文件"
        aria-label="搜索文件"
       class="ui-input" /><button class="ui-button">搜索</button>
    </form>
  </header>
  <ActionFeedback :error="failure" />
  <div class="downloads-layout">
    <aside class="ui-card">
      <button class="ui-button" @click="category = 0">全部分类</button
      ><button
        v-for="cate in data?.categories ?? []"
        :key="cate.id"
        class="ui-tab" :class="['download-category', { active: category === cate.id }]"
        @click="category = cate.id"
      >
        <Folder :size="16" />{{ cate.name }}<small>{{ cate.file_count }}</small>
      </button>
    </aside>
    <section class="ui-card">
      <PageState
        :loading="loading"
        :error="error"
        :empty="!data?.list.length"
        @retry="reload"
        ><article
          class="download-row"
          v-for="file in data?.list"
          :key="file.id"
        >
          <Download :size="24" />
          <div>
            <h2>{{ file.title }}</h2>
            <p class="ui-muted">{{ file.description }}</p>
            <small class="ui-muted"
              >下载 {{ file.downloads }} 次
              <span v-if="file.clientsonly || file.productdownload"
                ><LockKeyhole :size="11" />{{
                  file.productdownload ? "需持有相应产品" : "需登录"
                }}</span
              ></small
            >
          </div>
          <button
            class="ui-button"
            :disabled="busy !== null"
            @click="download(file)"
          >
            {{ busy === file.id ? "下载中…" : "下载" }}
          </button>
        </article>
        <Pagination v-model:page="page" :limit="20" :total="data?.total ?? 0"
      /></PageState>
    </section>
  </div>
</template>
<style scoped>
.downloads-layout {
  display: grid;
  grid-template-columns: 220px minmax(0, 1fr);
  gap: var(--space-6);
  align-items: start;
}
.download-category {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  width: 100%;
  border: 0;
  background: transparent;
  color: var(--color-text);
  padding: var(--space-3);
  text-align: left;
  border-radius: var(--radius-control);
}
.download-category.active {
  background: var(--color-brand-soft);
  color: var(--color-brand);
}
.download-category small {
  margin-left: auto;
}
.download-row {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  padding: var(--space-5) 0;
  border-bottom: 1px solid var(--color-border);
}
.download-row > div {
  flex: 1;
}
.download-row h2 {
  font-size: var(--font-size-base);
}
@media (max-width: 700px) {
  .downloads-layout {
    grid-template-columns: 1fr;
  }
}
</style>
