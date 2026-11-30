<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Search } from "@lucide/vue";
import DOMPurify from "dompurify";
import { useResource } from "@/composables/useResource";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import { date } from "@/utils/format";
interface Log {
  id: number;
  description: string;
  description_parts?: { text: string }[];
  ip: string;
  port?: string;
  user: string;
  create_time: number;
}
const route = useRoute();
const router = useRouter();
const type = computed(() =>
  ["system", "login", "api"].includes(String(route.query.type))
    ? String(route.query.type)
    : "system",
);
const page = ref(1);
const keywords = ref("");
const search = ref("");
const limit = 20;
const query = computed(() => ({
  page: page.value,
  limit,
  keywords: search.value,
}));
const endpoint = computed(() => `/log/${type.value}`);
const { data, loading, error, reload } = useResource<{
  log: Log[];
  total: number;
}>(endpoint, query);
watch(type, () => {
  page.value = 1;
});
function plain(log: Log) {
  if (Array.isArray(log.description_parts))
    return log.description_parts.map((part) => part.text).join("");
  const text = DOMPurify.sanitize(String(log.description ?? ""), {
    ALLOWED_TAGS: [],
    ALLOWED_ATTR: [],
  });
  const element = document.createElement("textarea");
  element.innerHTML = text;
  return element.value;
}
function submitSearch() {
  page.value = 1;
  search.value = keywords.value;
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>操作日志</h1>
        <p>查看账号访问与业务操作记录</p>
      </div>
    </header>
    <section class="ui-card">
      <div class="ui-toolbar">
        <div class="ui-tabs" role="tablist" aria-label="日志类型">
          <button
            v-for="item in [
              { id: 'system', label: '系统日志' },
              { id: 'login', label: '登录日志' },
              { id: 'api', label: 'API 日志' },
            ]"
            :key="item.id"
            class="ui-tab"
            type="button"
            role="tab"
            :aria-selected="type === item.id"
            @click="router.replace({ query: { type: item.id } })"
          >
            {{ item.label }}
          </button>
        </div>
        <form class="ui-search" @submit.prevent="submitSearch">
          <label class="sr-only" for="log-search">搜索描述或 IP</label
          ><input
            id="log-search"
            v-model="keywords"
            class="ui-input"
            placeholder="搜索描述或 IP"
          /><button class="ui-button" aria-label="搜索日志" type="submit">
            <Search :size="17" aria-hidden="true" />
          </button>
        </form>
      </div>
      <PageState
        :loading="loading"
        :error="error"
        :empty="!data?.log.length"
        @retry="reload"
        ><div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>时间</th>
                <th>操作描述</th>
                <th>IP / 端口</th>
                <th>操作人</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="log in data?.log" :key="log.id">
                <td>{{ date(log.create_time) }}</td>
                <td class="log-description">{{ plain(log) }}</td>
                <td>{{ log.ip }}{{ log.port ? `:${log.port}` : "" }}</td>
                <td>{{ log.user || "—" }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination
          v-model:page="page"
          :limit="limit"
          :total="Number(data?.total || 0)"
      /></PageState>
    </section>
  </div>
</template>
<style scoped>
.log-description {
  white-space: normal;
  min-width: 240px;
  max-width: 600px;
  overflow-wrap: anywhere;
}
</style>
