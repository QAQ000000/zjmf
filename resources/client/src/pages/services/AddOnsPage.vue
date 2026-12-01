<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ArrowLeft } from "@lucide/vue";
import { request, errorMessage } from "@/api/http";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
import { money, date } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface Packet {
  id: number;
  name: string;
  capacity: number;
  price: string | number;
  available: boolean;
}
interface AddOns {
  host_id: number;
  currency: { prefix: string; suffix: string };
  packets: Packet[];
  usage: {
    limit: number;
    used: number;
    packets: {
      name: string;
      capacity: number;
      price: string | number;
      pay_time: number;
      used: number;
      leave: number;
    }[];
  };
  reinstall: {
    available: boolean;
    price: string | number | null;
    allowed: boolean;
    used: number | null;
    maximum: number | null;
    message: string;
  };
}
withDefaults(defineProps<{ embedded?: boolean }>(), { embedded: false });
const route = useRoute(),
  router = useRouter(),
  auth = useAuthStore(),
  checkout = useCheckoutStore(),
  id = computed(() => String(route.params.id)),
  busy = ref(false),
  failure = ref("");
const { data, loading, error, reload } = useResource<AddOns>(
  computed(() => `/hosts/${id.value}/addons`),
);
const hasFlow = computed(() =>
  Boolean(
    data.value &&
    (data.value.usage.limit > 0 ||
      data.value.usage.packets.length ||
      data.value.packets.length),
  ),
);
const hasReinstall = computed(() =>
  Boolean(
    data.value &&
    (data.value.reinstall.available ||
      data.value.reinstall.allowed ||
      data.value.reinstall.used !== null ||
      data.value.reinstall.maximum !== null),
  ),
);
let version = 0;
watch(
  id,
  () => {
    version++;
    busy.value = false;
    failure.value = "";
  },
  { flush: "sync" },
);
onBeforeUnmount(() => {
  version++;
});
async function buy(kind: "flow" | "reinstall", packet?: Packet) {
  if (busy.value || loading.value || !data.value || !auth.can("orders")) return;
  if (
    kind === "flow" &&
    (!packet ||
      !packet.available ||
      !data.value.packets.some((row) => row.id === packet.id && row.available))
  )
    return;
  if (kind === "reinstall" && !data.value.reinstall.available) return;
  const current = version,
    hostId = id.value;
  const label = kind === "flow" ? `流量包“${packet!.name}”` : "1 次重装次数",
    price = kind === "flow" ? packet!.price : data.value.reinstall.price;
  if (
    !(await confirmAction({
      title: "订购服务增值项目",
      message: `确认订购${label}，金额 ${data.value.currency.prefix}${money(price)}${data.value.currency.suffix}？将生成待支付账单，付款后由服务端发放。`,
      detail: `服务 #${id.value}。费用与发放结果以服务器确认记录为准。`,
      confirmLabel: "确认订购",
      tone: "primary",
    }))
  )
    return;
  if (
    current !== version ||
    hostId !== id.value ||
    busy.value ||
    loading.value ||
    !auth.can("orders")
  )
    return;
  busy.value = true;
  failure.value = "";
  try {
    const result = await request<{ invoiceid: number }>(
      `/hosts/${hostId}/addons/${kind}`,
      {
        method: "POST",
        body: kind === "flow" ? { packet_id: packet!.id } : {},
      },
    );
    if (current !== version) return;
    if (
      !Number.isSafeInteger(Number(result.data?.invoiceid)) ||
      Number(result.data.invoiceid) <= 0
    )
      throw new Error("订购结果缺少账单编号，请刷新确认");
    checkout.capture(result.data, result.status);
    if (auth.can("invoices"))
      await router.push(`/payment/${result.data.invoiceid}`);
    else await router.push("/checkout/complete");
  } catch (failureValue) {
    if (current === version) failure.value = errorMessage(failureValue);
  } finally {
    if (current === version) busy.value = false;
  }
}
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <RouterLink :to="`/services/${id}`" class="ui-muted"
        ><ArrowLeft :size="14" /> 服务详情</RouterLink
      >
      <h1 class="ui-page-title">附加服务</h1>
      <p class="ui-muted">流量包与重装次数以服务端可售配置为准，付款后发放。</p>
    </div>
  </header>
  <ActionFeedback :error="failure" /><PageState
    :loading="loading"
    :error="error"
    @retry="reload"
    ><div v-if="data" class="addons-grid">
      <section v-if="hasFlow" class="ui-card">
        <h2>流量使用情况</h2>
        <dl class="ui-description">
          <dt>本期配额</dt>
          <dd>
            {{
              data.usage.limit > 0
                ? `${money(data.usage.limit)} GB`
                : "不限或未设置"
            }}
          </dd>
          <dt>当前用量</dt>
          <dd>{{ money(data.usage.used) }} GB</dd>
          <template v-if="data.usage.limit > 0"
            ><dt>剩余额度</dt>
            <dd>
              {{ money(Math.max(0, data.usage.limit - data.usage.used)) }} GB
            </dd></template
          >
        </dl>
        <h3>本期已购流量包</h3>
        <div class="ui-table-wrap" v-if="data.usage.packets.length">
          <table class="ui-table">
            <thead>
              <tr>
                <th>名称</th>
                <th>容量 / 剩余</th>
                <th>支付时间</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(packet, index) in data.usage.packets" :key="index">
                <td>{{ packet.name }}</td>
                <td>{{ packet.capacity }} / {{ packet.leave }} GB</td>
                <td>{{ date(packet.pay_time) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="ui-muted">本期暂无已购流量包。</p>
      </section>
      <section v-if="data.packets.length" class="ui-card">
        <h2>订购流量包</h2>
        <p v-if="!auth.can('orders')" class="ui-notice">
          当前子账户可查看报价，订购附加服务需要订单权限。
        </p>
        <div class="packet-list">
          <article v-for="packet in data.packets" :key="packet.id">
            <div>
              <h3>{{ packet.name }}</h3>
              <p class="ui-muted">{{ packet.capacity }} GB</p>
            </div>
            <strong
              >{{ data.currency.prefix }}{{ money(packet.price)
              }}{{ data.currency.suffix }}</strong
            ><button
              class="ui-button ui-button--primary"
              :disabled="busy || !packet.available || !auth.can('orders')"
              @click="buy('flow', packet)"
            >
              {{ packet.available ? "立即订购" : "暂不可售" }}
            </button>
          </article>
        </div>
      </section>
      <section v-if="hasReinstall" class="ui-card">
        <h2>重装次数</h2>
        <p>{{ data.reinstall.message }}</p>
        <dl class="ui-description">
          <template v-if="data.reinstall.used !== null"
            ><dt>本周已用</dt>
            <dd>{{ data.reinstall.used }} 次</dd></template
          ><template v-if="data.reinstall.maximum !== null"
            ><dt>本周可用总额</dt>
            <dd>
              {{
                data.reinstall.maximum === 0
                  ? "不限"
                  : `${data.reinstall.maximum} 次`
              }}
            </dd></template
          >
        </dl>
        <div v-if="data.reinstall.available" class="ui-inline">
          <strong
            >{{ data.currency.prefix }}{{ money(data.reinstall.price)
            }}{{ data.currency.suffix }} / 次</strong
          ><button
            class="ui-button ui-button--primary"
            :disabled="busy || !auth.can('orders')"
            @click="buy('reinstall')"
          >
            购买 1 次重装次数
          </button>
        </div>
        <RouterLink
          v-else-if="data.reinstall.allowed && auth.can('manageproducts')"
          class="ui-button"
          :to="`/services/${id}/reinstall`"
          >前往重装系统</RouterLink
        >
      </section>
      <section
        v-if="!hasFlow && !hasReinstall"
        class="ui-card ui-state addons-empty"
      >
        当前产品暂无可用附加服务。
      </section>
    </div></PageState
  >
</template>
<style scoped>
.addons-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-6);
}
.addons-empty {
  grid-column: 1 / -1;
}
.packet-list article {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  padding: var(--space-4) 0;
  border-bottom: 1px solid var(--color-border);
}
.packet-list article > div {
  flex: 1;
}
.packet-list h3,
.packet-list p {
  margin: 0.2rem 0;
}
.packet-list strong {
  color: var(--color-brand);
  white-space: nowrap;
}
.packet-list .ui-button {
  white-space: nowrap;
}
@media (max-width: 900px) {
  .addons-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 520px) {
  .packet-list article {
    flex-wrap: wrap;
  }
  .packet-list article > div {
    flex-basis: 60%;
  }
}
</style>
