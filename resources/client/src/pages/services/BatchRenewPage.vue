<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { request, errorMessage } from "@/api/http";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
import { money, date } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface Host {
  id: number;
  name: string;
  dedicatedip: string;
  amount: string;
  saleproducts: string;
  billingcycle: string;
  nextduedate: number;
  nextduedate_renew: number;
  allow_billingcycle: {
    billingcycle: string;
    billingcycle_zh: string;
    amount: string;
    saleproducts: string;
  }[];
}
interface Preview {
  hosts: Host[];
  total: string;
  totalsale: string;
  currency: { prefix: string; suffix: string };
}
const route = useRoute(),
  router = useRouter(),
  auth = useAuthStore(),
  checkoutStore = useCheckoutStore(),
  cycles = ref<Record<string, string>>({}),
  busy = ref(false),
  failure = ref(""),
  accepted = ref(false);
const ids = computed(() => [
  ...new Set(
    String(route.query.ids ?? "")
      .split(",")
      .filter((value) => /^[1-9][0-9]*$/.test(value))
      .map(Number),
  ),
]);
const query = computed(() => ({
  ids: ids.value,
  ...Object.fromEntries(
    Object.entries(cycles.value).map(([id, cycle]) => [
      `billingcycles[${id}]`,
      cycle,
    ]),
  ),
}));
const { data, loading, error, reload } = useResource<Preview>(
  ref("/hosts/renew/batch"),
  query,
);
watch([query, data], () => {
  accepted.value = false;
});
async function submit() {
  if (
    busy.value ||
    loading.value ||
    !data.value?.hosts.length ||
    !accepted.value ||
    !auth.can("orders")
  )
    return;
  busy.value = true;
  failure.value = "";
  try {
    const hostIds = data.value.hosts.map((host) => host.id),
      billingcycles = Object.fromEntries(
        data.value.hosts.map((host) => [
          host.id,
          cycles.value[host.id] || host.billingcycle,
        ]),
      );
    const result = await request<{ invoice_id?: number; invoiceid?: number }>(
      "/hosts/renew/batch",
      { method: "POST", body: { ids: hostIds, billingcycles } },
    );
    checkoutStore.capture(result.data, result.status);
    const invoice = checkoutStore.receipt?.invoiceId;
    if (invoice)
      await router.push(
        auth.can("invoices") ? `/payment/${invoice}` : "/checkout/complete",
      );
    else if (result.status === 1001) await router.push("/services");
    else throw new Error("续费结果缺少账单编号，请刷新确认");
  } catch (failureValue) {
    failure.value = errorMessage(failureValue);
    accepted.value = false;
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">批量续费</h1>
      <p class="ui-muted">仅对您选中且满足续费条件的服务生成报价。</p>
    </div>
    <RouterLink to="/services" class="ui-button">返回服务列表</RouterLink>
  </header>
  <ActionFeedback :error="failure" /><PageState
    :loading="loading"
    :error="error"
    @retry="reload"
    ><section class="ui-card" v-if="data">
      <p v-if="data.hosts.length < ids.length" class="ui-notice">
        部分服务不符合续费条件，以下为可续费项目。
      </p>
      <div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>产品 / IP</th>
              <th>当前到期</th>
              <th>续费周期</th>
              <th>续费后到期</th>
              <th>金额</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="host in data.hosts" :key="host.id">
              <td>
                {{ host.name
                }}<small class="ui-block ui-muted"
                  >#{{ host.id }} {{ host.dedicatedip }}</small
                >
              </td>
              <td>{{ date(host.nextduedate) }}</td>
              <td>
                <select
                  class="ui-input"
                  :value="cycles[host.id] || host.billingcycle"
                  :disabled="busy"
                  :aria-label="`服务${host.id}续费周期`"
                  @change="
                    cycles[host.id] = ($event.target as HTMLSelectElement).value
                  "
                >
                  <option
                    v-for="cycle in host.allow_billingcycle"
                    :key="cycle.billingcycle"
                    :value="cycle.billingcycle"
                  >
                    {{ cycle.billingcycle_zh }}
                  </option>
                </select>
              </td>
              <td>{{ date(host.nextduedate_renew) }}</td>
              <td>
                {{ data.currency.prefix
                }}{{ money(Number(host.amount) - Number(host.saleproducts)) }}
              </td>
            </tr>
            <tr v-if="!data.hosts.length">
              <td class="ui-empty" colspan="5">没有可续费的服务</td>
            </tr>
          </tbody>
        </table>
      </div>
      <form class="ui-stack" v-if="data.hosts.length" @submit.prevent="submit">
        <h2>
          应付总额
          <strong class="ui-amount"
            >{{ data.currency.prefix
            }}{{ money(Number(data.total) - Number(data.totalsale))
            }}{{ data.currency.suffix }}</strong
          >
        </h2>
        <label class="ui-checkbox"
          ><input
            v-model="accepted"
            type="checkbox"
            :disabled="busy"
            required
          />已确认上述周期、到期时间与续费金额</label
        >
        <p v-if="!auth.can('orders')" class="ui-error">
          当前子账户可查看报价，发起续费需要订单权限。
        </p>
        <button
          class="ui-button ui-button--primary"
          :disabled="busy || !accepted || !auth.can('orders')"
        >
          {{ busy ? "正在生成账单…" : "确认批量续费" }}
        </button>
      </form>
    </section></PageState
  >
</template>
