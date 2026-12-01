<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { useResource } from "@/composables/useResource";
import { date, money } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
type Row = {
  id?: number;
  trans_id?: string;
  invoice_id?: number;
  relid?: number;
  description?: string;
  gateway?: string;
  payment_zh?: string;
  amount_in?: string;
  amount_out?: string;
  amount?: string;
  num?: string;
  reason?: string;
  des?: string;
  create_time?: number;
  pay_time?: number;
};
const route = useRoute(),
  kind = ref(String(route.query.type ?? "funds")),
  page = ref(1),
  limit = 20;
const endpoints: Record<string, string> = {
  funds: "/transactions/funds",
  credit: "/transactions/credit",
  recharges: "/transactions/recharges",
  refunds: "/transactions/refunds",
  withdrawals: "/transactions/withdrawals",
};
const { data, loading, error, reload } = useResource<{
  accounts?: Row[];
  list?: Row[];
  invoices?: Row[];
  rows?: Row[];
  total?: number;
  count?: number;
}>(
  computed(() => endpoints[kind.value] ?? endpoints.funds!),
  computed(() => ({ page: page.value, limit })),
);
const rows = computed(
  () =>
    data.value?.accounts ??
    data.value?.list ??
    data.value?.invoices ??
    data.value?.rows ??
    [],
);
watch(kind, () => (page.value = 1));
</script>
<template>
  <h1 class="ui-page-title">交易记录</h1>
  <section class="ui-card">
    <div class="ui-tabs">
      <button
        v-for="(label, key) in {
          funds: '交易流水',
          credit: '余额记录',
          recharges: '充值记录',
          refunds: '退款记录',
          withdrawals: '提现记录',
        }"
        :key="key"
        class="ui-tab" :class="{ active: kind === key }"
        @click="kind = key"
      >
        {{ label }}
      </button>
    </div>
    <PageState
      :loading="loading"
      :error="error"
      :empty="!rows.length"
      @retry="reload"
      ><div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>流水编号</th>
              <th>时间</th>
              <th>描述 / 支付方式</th>
              <th>金额</th>
              <th>账单</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="row.id ?? index">
              <td>{{ row.trans_id || row.id || "—" }}</td>
              <td>{{ date(row.pay_time ?? row.create_time) }}</td>
              <td>
                {{
                  row.description ||
                  row.reason ||
                  row.des ||
                  row.payment_zh ||
                  row.gateway ||
                  "—"
                }}
              </td>
              <td>
                {{
                  money(
                    row.amount ??
                      row.amount_in ??
                      row.num ??
                      (row.amount_out ? 0 : undefined),
                  )
                }}<small v-if="Number(row.amount_out) > 0" class="ui-block"
                  >支出 {{ money(row.amount_out) }}</small
                >
              </td>
              <td>
                <RouterLink
                  v-if="row.invoice_id || row.relid"
                  :to="`/billing/${row.invoice_id || row.relid}`"
                  >#{{ row.invoice_id || row.relid }}</RouterLink
                ><span v-else>—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination
        v-model:page="page"
        :limit="limit"
        :total="Number(data?.total ?? data?.count ?? 0)"
    /></PageState>
  </section>
</template>
