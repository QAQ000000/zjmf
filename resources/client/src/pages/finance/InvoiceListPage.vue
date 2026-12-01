<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useResource } from "@/composables/useResource";
import { request, errorMessage } from "@/api/http";
import { money, date, enumLabel } from "@/utils/format";
import { useAuthStore } from "@/stores/auth";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface Invoice {
  id: number;
  invoice_num: string;
  create_time: number;
  due_time: number;
  status: string;
  total: string;
  payment: string;
  type: string;
}
const route = useRoute(),
  router = useRouter(),
  page = ref(1),
  limit = 20,
  status = ref(String(route.query.status ?? "")),
  search = ref(""),
  keywords = ref(""),
  selected = ref<number[]>([]),
  pending = ref(false),
  failure = ref("");
const auth = useAuthStore();
const typeLabel = (value: unknown) =>
  enumLabel(auth.bootstrap?.labels?.invoice_type, value);
const query = computed(() => ({
  page: page.value,
  limit,
  status: status.value,
  keywords: keywords.value,
}));
const { data, loading, error, reload } = useResource<{
  list: Invoice[];
  total: number;
  currency: { prefix: string; suffix: string };
}>(ref("/invoices"), query);
watch([page, status, keywords, data], () => {
  selected.value = [];
});
watch([status, keywords], () => {
  page.value = 1;
});
async function combine() {
  const ids = selected.value.filter((id) =>
    data.value?.list.some((row) => row.id === id && row.status === "Unpaid"),
  );
  if (ids.length < 2 || pending.value) return;
  pending.value = true;
  failure.value = "";
  try {
    const result = await request<{ id: number }>("/invoices/combines", {
      method: "POST",
      body: { ids },
    });
    selected.value = [];
    if (
      !Number.isInteger(Number(result.data?.id)) ||
      Number(result.data.id) <= 0
    )
      throw new Error("接口未返回有效账单编号");
    await router.push(
      `/${result.status === 1001 ? "billing" : "payment"}/${result.data.id}`,
    );
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">账单管理</h1>
      <p>查看订购、续费与充值账单。</p>
    </div>
    <RouterLink to="/transactions" class="ui-button">交易记录</RouterLink>
  </header>
  <section class="ui-card">
    <div class="ui-toolbar">
      <div class="ui-tabs">
        <button
          v-for="(label, key) in {
            '': '全部',
            Unpaid: '待支付',
            Paid: '已支付',
            Cancelled: '已取消',
          }"
          :key="key"
          class="ui-tab" :class="{ active: status === key }"
          @click="status = key"
        >
          {{ label }}
        </button>
      </div>
      <form class="ui-search" @submit.prevent="keywords = search">
        <input
          v-model="search"
          placeholder="搜索账单编号"
          aria-label="搜索账单编号"
         class="ui-input" /><button class="ui-button">搜索</button>
      </form>
    </div>
    <ActionFeedback :error="failure" /><PageState
      :loading="loading"
      :error="error"
      :empty="!data?.list.length"
      @retry="reload"
      ><div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>选择</th>
              <th>账单编号</th>
              <th>创建时间</th>
              <th>到期时间</th>
              <th>金额</th>
              <th>状态</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data?.list" :key="row.id">
              <td>
                <input
                  v-if="row.status === 'Unpaid'"
                  type="checkbox"
                  v-model="selected"
                  :value="row.id"
                  :aria-label="`选择账单${row.id}`"
                />
              </td>
              <td>
                <RouterLink :to="`/billing/${row.id}`"
                  >#{{ row.invoice_num || row.id }}</RouterLink
                ><small class="ui-muted ui-block">{{
                  typeLabel(row.type)
                }}</small>
              </td>
              <td>{{ date(row.create_time) }}</td>
              <td>{{ date(row.due_time) }}</td>
              <td>{{ data?.currency.prefix }}{{ money(row.total) }}</td>
              <td><StatusBadge :status="row.status" /></td>
              <td>
                <RouterLink
                  class="ui-button"
                  :to="`/${row.status === 'Unpaid' ? 'payment' : 'billing'}/${row.id}`"
                  >{{ row.status === "Unpaid" ? "支付" : "详情" }}</RouterLink
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="ui-toolbar">
        <button
          class="ui-button"
          :disabled="selected.length < 2 || pending"
          @click="combine"
        >
          合并选中账单 ({{ selected.length }})</button
        ><Pagination
          v-model:page="page"
          :total="data?.total ?? 0"
          :limit="limit"
        /></div
    ></PageState>
  </section>
</template>
