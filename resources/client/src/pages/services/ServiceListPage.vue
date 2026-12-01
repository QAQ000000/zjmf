<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Search, Plus, ArrowUpDown } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import PageState from "@/components/PageState.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import Pagination from "@/components/Pagination.vue";
import { date, money, enumLabel } from "@/utils/format";

interface Host {
  id: number;
  product_name: string;
  domain: string;
  dedicatedip: string;
  remark: string;
  domainstatus: string;
  amount: string;
  billingcycle: string;
  nextduedate: number;
  host_cancel?: { type?: string };
}
const route = useRoute(),
  router = useRouter(),
  selected = ref<number[]>([]),
  auth = useAuthStore();
const page = ref(1),
  limit = 20,
  search = ref(""),
  keywords = ref(""),
  status = ref(
    typeof route.query.domainstatus === "string"
      ? route.query.domainstatus
      : "",
  ),
  orderby = ref("id"),
  sort = ref("desc");
const cycleLabel = (value: unknown) =>
  enumLabel(auth.bootstrap?.labels?.billing_cycle, value);
const query = computed(() => ({
  page: page.value,
  limit,
  keywords: keywords.value,
  ...(status.value ? { domainstatus: [status.value] } : {}),
  cate_id: route.query.cate_id ?? 0,
  orderby: orderby.value,
  sort: sort.value,
}));
const { data, loading, error, reload } = useResource<{
  host: Host[];
  total: number;
  domainstatus: Record<string, string>;
}>(ref("/hosts"), query);
watch(
  () => route.query.domainstatus,
  (value) => {
    status.value = typeof value === "string" ? value : "";
  },
);
watch([keywords, status], () => {
  page.value = 1;
});
watch([query, data], () => {
  selected.value = [];
});
function batchRenew() {
  const ids = selected.value.filter((id) =>
    data.value?.host.some((host) => host.id === id),
  );
  if (ids.length && ids.length === selected.value.length)
    void router.push({
      path: "/services/renew/batch",
      query: { ids: ids.join(",") },
    });
}
function order(field: string) {
  sort.value =
    orderby.value === field && sort.value === "desc" ? "asc" : "desc";
  orderby.value = field;
}
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">产品 / 服务</h1>
      <p>查看资源状态，管理您的产品与到期续费。</p>
    </div>
    <RouterLink to="/catalog" class="ui-button ui-button--primary"
      ><Plus :size="16" />购买产品</RouterLink
    >
  </header>
  <section class="ui-card">
    <div class="ui-toolbar">
      <div class="ui-tabs">
        <button class="ui-tab" :class="{ active: !status }" @click="status = ''">全部</button
        ><button
          v-for="(label, key) in {
            Active: '使用中',
            Pending: '待开通',
            Suspended: '已暂停',
          }"
          :key="key"
          class="ui-tab" :class="{ active: status === key }"
          @click="status = key"
        >
          {{ label }}
        </button>
      </div>
      <form class="ui-search" @submit.prevent="keywords = search">
        <Search :size="16" /><input
          v-model="search"
          aria-label="搜索产品、IP或备注"
          placeholder="搜索产品、IP 或备注"
         class="ui-input" /><button class="ui-button" type="submit">搜索</button>
      </form>
    </div>
    <PageState
      :loading="loading"
      :error="error"
      :empty="!data?.host?.length"
      @retry="reload"
      ><div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>选择</th>
              <th>
                <button class="ui-sort" @click="order('id')">
                  产品 <ArrowUpDown :size="13" />
                </button>
              </th>
              <th>IP 地址 / 标识</th>
              <th>状态</th>
              <th>价格 / 周期</th>
              <th>
                <button class="ui-sort" @click="order('nextduedate')">
                  到期时间 <ArrowUpDown :size="13" />
                </button>
              </th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="host in data?.host" :key="host.id">
              <td>
                <input
                  v-model="selected"
                  type="checkbox"
                  :value="host.id"
                  :aria-label="`选择服务${host.id}`"
                />
              </td>
              <td>
                <RouterLink :to="`/services/${host.id}`">{{
                  host.product_name
                }}</RouterLink
                ><small class="ui-block ui-muted"
                  >#{{ host.id }} {{ host.remark }}</small
                >
              </td>
              <td>{{ host.dedicatedip || host.domain || "—" }}</td>
              <td>
                <StatusBadge :status="host.domainstatus" /><small
                  class="ui-block ui-muted"
                  v-if="host.host_cancel?.type"
                  >已申请取消</small
                >
              </td>
              <td>
                {{ auth.bootstrap?.currency?.prefix }}{{ money(host.amount)
                }}<small class="ui-block ui-muted">{{
                  cycleLabel(host.billingcycle)
                }}</small>
              </td>
              <td>{{ date(host.nextduedate) }}</td>
              <td>
                <RouterLink class="ui-link" :to="`/services/${host.id}`"
                  >管理</RouterLink
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <button
        class="ui-button"
        :disabled="!selected.length || loading"
        @click="batchRenew"
      >
        批量续费 ({{ selected.length }})</button
      ><Pagination
        v-model:page="page"
        :limit="limit"
        :total="Number(data?.total ?? 0)"
    /></PageState>
  </section>
</template>
